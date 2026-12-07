<?php

namespace App\Http\Controllers;

use App\Models\TaForm;
use App\Services\EmployeeLookupService;
use App\Services\RequestProgress;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Numbers for the Home dashboard: TA and Corrective requests of one year.
class DashboardController extends Controller
{
    // ?from=YYYY-MM-DD&to=YYYY-MM-DD (by date requested). Default: January 1 of this year to today.
    public function index(Request $request, EmployeeLookupService $people, RequestProgress $progress)
    {
        $progress->autoConfirmDue();

        $from = $this->date($request->query('from')) ?? now()->startOfYear();
        $to = $this->date($request->query('to')) ?? now()->startOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $inRange = TaForm::query()->whereBetween('request_date', [$from->toDateString(), $to->toDateString()]);

        // A request that was converted is counted once, under the type it ended up as.
        $forms = (clone $inRange)
            ->whereNull('reclassified_to_id')
            ->whereIn('type', ['TA', 'CM'])
            ->get(['id', 'type', 'status', 'request_date', 'request_time', 'action_taken_date', 'action_taken_time',
                'completed_date', 'completed_time', 'equipment', 'division_id', 'it_personnel_id']);

        $reclassified = (clone $inRange)->whereNotNull('reclassified_to_id')->count();

        // Completed = confirmed by the employee (or auto-confirmed). Its turnaround still ends at the
        // technician's Complete; one waiting for confirmation is not counted yet, as it may be turned back.
        $completed = $forms->where('status', 'completed');
        $minutes = $this->turnaroundMinutes($completed);

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => [
                'all' => $forms->count(),
                'ta' => $forms->where('type', 'TA')->count(),
                'cm' => $forms->where('type', 'CM')->count(),
                'completed' => $completed->count(),
                'pending' => $forms->count() - $completed->count(),
                'reclassified' => $reclassified,
                'avg_turnaround_minutes' => $this->average($minutes),
                // Same average for each type, to compare how fast TA and Corrective requests are done
                'avg_turnaround_minutes_ta' => $this->average($minutes->only($forms->where('type', 'TA')->pluck('id')->all())),
                'avg_turnaround_minutes_cm' => $this->average($minutes->only($forms->where('type', 'CM')->pluck('id')->all())),
                // Completed requests left out of the turnaround: no completion time, or completed before requested
                'excluded_from_turnaround' => $completed->count() - $minutes->count(),
            ],
            'timeline' => $this->timeline($forms, $from, $to),
            'by_division' => $this->byDivision($forms),
            'top_equipment' => $this->topEquipment($forms),
            'by_it_personnel' => $this->byItPersonnel($forms, $people),
            'turnaround' => $this->turnaround($forms, $minutes),
            'turnaround_split' => $this->turnaroundSplit($completed),
        ]);
    }

    // Turnaround split in two, so a long wait in the queue is not mistaken for slow work:
    //   waiting = requested -> action taken (in the queue, no one has started yet)
    //   service = action taken -> completed (ICT is working on it)
    // Only completed requests with all three dates and times, in the right order, are counted.
    private function turnaroundSplit($completed): array
    {
        $rows = $completed
            ->filter(fn ($f) => $f->request_time && $f->action_taken_date && $f->action_taken_time && $f->completed_time)
            ->map(function ($f) {
                $requested = Carbon::parse($f->request_date . ' ' . $f->request_time);
                $started = Carbon::parse($f->action_taken_date . ' ' . $f->action_taken_time);
                $done = Carbon::parse($f->completed_date . ' ' . $f->completed_time);

                return [
                    'type' => $f->type,
                    'waiting' => $requested->diffInMinutes($started, false),
                    'service' => $started->diffInMinutes($done, false),
                ];
            })
            ->filter(fn ($r) => $r['waiting'] >= 0 && $r['service'] >= 0);

        $summary = function ($group) {
            $waiting = $this->average($group->pluck('waiting'));
            $service = $this->average($group->pluck('service'));

            return [
                'count' => $group->count(),
                'avg_waiting_minutes' => $waiting,
                'avg_service_minutes' => $service,
                'avg_total_minutes' => $waiting === null ? null : $waiting + $service,
            ];
        };

        return [
            'all' => $summary($rows),
            'ta' => $summary($rows->where('type', 'TA')),
            'cm' => $summary($rows->where('type', 'CM')),
            // Completed, but left out: no action taken date/time, or the times are out of order
            'excluded' => $completed->count() - $rows->count(),
        ];
    }

    private function date(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        }
        catch (\Throwable $e) {
            return null;
        }
    }

    // Requests per day (ranges up to 31 days) or per month, split by type
    private function timeline($forms, Carbon $from, Carbon $to): array
    {
        $daily = $from->diffInDays($to) < 31;
        $multiYear = $from->year !== $to->year;

        $keys = [];
        $labels = [];
        $cursor = $daily ? $from->copy() : $from->copy()->startOfMonth();

        while ($cursor->lte($to)) {
            $keys[] = $cursor->format($daily ? 'Y-m-d' : 'Y-m');
            $labels[] = $cursor->format($daily ? 'M j' : ($multiYear ? 'M Y' : 'M'));
            $daily ? $cursor->addDay() : $cursor->addMonth();
        }

        $ta = array_fill_keys($keys, 0);
        $cm = array_fill_keys($keys, 0);

        foreach ($forms as $f) {
            $key = Carbon::parse($f->request_date)->format($daily ? 'Y-m-d' : 'Y-m');

            if (isset($ta[$key])) {
                $f->type === 'CM' ? $cm[$key]++ : $ta[$key]++;
            }
        }

        return [
            'unit' => $daily ? 'day' : 'month',
            'labels' => $labels,
            'ta' => array_values($ta),
            'cm' => array_values($cm),
        ];
    }

    // Requests per division, shown by office code (LHSD, MSD, ...)
    private function byDivision($forms): array
    {
        $codes = DB::connection('hris')->table('divisions')->pluck('office', 'id');

        $rows = $forms->groupBy('division_id')
            ->map(fn ($group, $id) => [
                'label' => $codes[$id] ?? 'Unassigned',
                'ta' => $group->where('type', 'TA')->count(),
                'cm' => $group->where('type', 'CM')->count(),
            ])
            ->sortByDesc(fn ($r) => $r['ta'] + $r['cm'])
            ->values();

        return [
            'labels' => $rows->pluck('label'),
            'ta' => $rows->pluck('ta'),
            'cm' => $rows->pluck('cm'),
        ];
    }

    // The 8 most frequent equipment names ("Printer" and " printer " count as one)
    private function topEquipment($forms): array
    {
        $rows = $forms
            ->filter(fn ($f) => trim((string) $f->equipment) !== '')
            ->groupBy(fn ($f) => mb_strtolower(trim($f->equipment)))
            ->map(fn ($group, $name) => ['label' => mb_convert_case($name, MB_CASE_TITLE), 'value' => $group->count()])
            ->sortByDesc('value')
            ->take(8)
            ->values();

        return ['labels' => $rows->pluck('label'), 'values' => $rows->pluck('value')];
    }

    // Requests handled by each ICT personnel (top 10)
    private function byItPersonnel($forms, EmployeeLookupService $people): array
    {
        $counts = $forms->whereNotNull('it_personnel_id')->countBy('it_personnel_id')->sortDesc()->take(10);
        $names = $people->byIds($counts->keys()->all());

        return [
            'labels' => $counts->keys()->map(fn ($id) => $names[$id]['full_name'] ?? "Employee #{$id}")->values(),
            'values' => $counts->values(),
        ];
    }

    // Minutes from request to completion, per completed request (keyed by id).
    // Left out: requests without a completion time (the duration would be a guess)
    // and requests "completed" before they were requested (an encoding error).
    private function turnaroundMinutes($completed)
    {
        return $completed
            ->filter(fn ($f) => $f->request_time && $f->completed_time)
            ->mapWithKeys(function ($f) {
                $start = Carbon::parse($f->request_date . ' ' . $f->request_time);
                $end = Carbon::parse($f->completed_date . ' ' . $f->completed_time);

                return [$f->id => $start->diffInMinutes($end, false)];
            })
            ->filter(fn ($m) => $m >= 0);
    }

    private function average($minutes): ?int
    {
        return $minutes->isEmpty() ? null : (int) round($minutes->avg());
    }

    // How long requests took, split by type: minute ranges under an hour, hour ranges above
    private function turnaround($forms, $minutes): array
    {
        $labels = [
            'Under 5 mins', '5-15 mins', '15-30 mins', '30-60 mins',
            '1-4 hrs', '4-8 hrs', '8-24 hrs', 'Over 24 hrs',
            'Not yet completed',
        ];
        $counts = ['TA' => array_fill_keys($labels, 0), 'CM' => array_fill_keys($labels, 0)];

        foreach ($forms as $f) {
            $type = $f->type === 'CM' ? 'CM' : 'TA';

            if ($f->status !== 'completed') {
                $counts[$type]['Not yet completed']++;
                continue;
            }

            if (! isset($minutes[$f->id])) {
                continue; // no completion time, or completed before requested
            }

            $m = $minutes[$f->id];
            $key = match (true) {
                $m < 5 => 'Under 5 mins',
                $m < 15 => '5-15 mins',
                $m < 30 => '15-30 mins',
                $m < 60 => '30-60 mins',
                $m < 240 => '1-4 hrs',
                $m < 480 => '4-8 hrs',
                $m < 1440 => '8-24 hrs',
                default => 'Over 24 hrs',
            };
            $counts[$type][$key]++;
        }

        return [
            'labels' => $labels,
            'ta' => array_values($counts['TA']),
            'cm' => array_values($counts['CM']),
        ];
    }
}
