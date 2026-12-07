<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequest;
use App\Models\TaForm;
use App\Models\TaFormReturn;
use App\Services\EmployeeLookupService;
use Illuminate\Support\Facades\DB;

// ICT side: requests filed by employees that are still waiting to be accepted,
// and requests the employee turned back ("Not yet" / "Report a problem") that ICT has not completed again
class IncomingRequestController extends Controller
{
    // All pending requests (High priority first, then oldest first) and their count, for the list and the bell
    public function index(EmployeeLookupService $people)
    {
        $returned = $this->returned($people);

        $pending = ServiceRequest::query()
            ->where('status', 'pending')
            ->orderByRaw("CASE WHEN priority = 'high' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->limit(100)
            ->with('attachments')
            ->get();

        return response()->json([
            'count' => ServiceRequest::where('status', 'pending')->count(),
            'latest_id' => $pending->max('id'),
            'data' => $this->present($pending, $people),
            // Stay in the bell until ICT presses Complete again
            'returned' => $returned,
            'latest_return_id' => collect($returned)->max('return_id'),
        ]);
    }

    // Requests back in progress because the employee said it is not fixed, newest first
    private function returned(EmployeeLookupService $people): array
    {
        $forms = TaForm::query()
            ->where('status', 'in_progress')
            ->whereNull('reclassified_to_id')
            ->whereHas('returns')
            ->get(['id', 'type', 'form_no', 'priority', 'equipment', 'complaint', 'requesting_personnel_id', 'it_personnel_id']);

        if ($forms->isEmpty()) {
            return [];
        }

        $lastReturns = TaFormReturn::whereIn('ta_form_id', $forms->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->unique('ta_form_id')
            ->keyBy('ta_form_id');

        $found = $people->byIds($forms->pluck('requesting_personnel_id')->merge($forms->pluck('it_personnel_id'))->filter()->unique()->all());

        return $forms->map(function ($f) use ($lastReturns, $found) {
            $r = $lastReturns[$f->id];

            return [
                'id' => $f->id,
                'return_id' => $r->id,
                'type' => $f->type,
                'form_no' => $f->form_no,
                'priority' => $f->priority,
                'equipment' => $f->equipment,
                'complaint' => $f->complaint,
                'kind' => $r->kind,     // rejected | reopened
                'reason' => $r->reason,
                'returned_at' => $r->created_at->toIso8601String(),
                'requesting_personnel' => $found[$f->requesting_personnel_id]['name'] ?? null,
                'it_personnel' => $found[$f->it_personnel_id]['name'] ?? null,
            ];
        })->sortByDesc('return_id')->values()->all();
    }

    // One request, to fill in the TA or Corrective form when accepting it
    public function show(ServiceRequest $serviceRequest, EmployeeLookupService $people)
    {
        return response()->json($this->present(collect([$serviceRequest->load('attachments')]), $people)[0]);
    }

    private function present($requests, EmployeeLookupService $people): array
    {
        $found = $people->byIds($requests->pluck('requesting_personnel_id')->all());
        $divisions = DB::connection('hris')->table('divisions')->pluck('description', 'id');
        $sections = DB::connection('hris')->table('sections')->pluck('station', 'id');

        return $requests->map(fn ($sr) => [
            'id' => $sr->id,
            'type' => $sr->type,
            'reference' => $sr->reference,
            'status' => $sr->status,
            'priority' => $sr->priority,
            'equipment' => $sr->equipment,
            'brand_model' => $sr->brand_model,
            'complaint' => $sr->complaint,
            'attachments' => $sr->attachmentList(),
            'division_id' => $sr->division_id,
            'section_id' => $sr->section_id,
            'division_name' => $divisions[$sr->division_id] ?? null,
            'section_name' => $sections[$sr->section_id] ?? null,
            'requesting_personnel' => $found[$sr->requesting_personnel_id] ?? null,
            'submitted_at' => optional($sr->created_at)->toIso8601String(),
        ])->values()->all();
    }
}
