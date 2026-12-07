<?php

namespace App\Services;

use App\Events\RequestProgressChanged;
use App\Models\ServiceRequest;
use App\Models\TaForm;
use App\Models\TaFormReturn;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Moves a TA / Corrective request along:
//   accepted --Start--> in_progress --Complete--> for_confirmation --employee "Yes" / auto--> completed
// The times of Start and Complete are taken by the server and cannot be typed or edited.
// The turnaround ends at the technician's last Complete; the employee's answer only checks it:
//   "Not yet" (or "Report a problem" after an auto-confirm) clears the Complete and the clock keeps running.
class RequestProgress
{
    private $audit;
    private $people;

    public function __construct(AuditLogger $audit, EmployeeLookupService $people)
    {
        $this->audit = $audit;
        $this->people = $people;
    }

    // ---------- ICT ----------

    public function start(Request $request, TaForm $taForm): TaForm
    {
        $form = DB::transaction(function () use ($taForm) {
            $form = $this->lockCurrent($taForm);

            if ($form->status !== 'accepted') {
                abort(422, 'This request was already started.');
            }

            $now = OfficeHours::now();
            $form->update([
                'status' => 'in_progress',
                'action_taken_date' => $now->toDateString(),
                'action_taken_time' => $now->format('H:i'),
            ]);

            return $form;
        });

        $this->audit->log($request, 'start', $form, "Started {$form->form_no}", [
            ['field' => 'Action taken', 'old' => null, 'new' => $this->stamp($form->action_taken_date, $form->action_taken_time)],
        ]);
        $this->notify('started', $form);

        return $form;
    }

    public function complete(Request $request, TaForm $taForm, string $remarks, ?string $findings): TaForm
    {
        $form = DB::transaction(function () use ($taForm, $remarks, $findings) {
            $form = $this->lockCurrent($taForm);

            if ($form->status !== 'in_progress') {
                abort(422, $form->status === 'accepted'
                    ? 'Press Start first, before completing this request.'
                    : 'This request was already completed.');
            }

            $now = OfficeHours::now();
            $data = [
                'status' => 'for_confirmation',
                'action_remarks' => $remarks,
                'completed_date' => $now->toDateString(),
                'completed_time' => $now->format('H:i'),
                // The employee has this long, counted in office hours, to answer "Is it fixed?"
                'confirm_due_at' => OfficeHours::addMinutes($now, (int) config('ta.auto_confirm_minutes'))->utc(),
            ];

            if ($findings !== null) {
                $data['findings'] = $findings;
            }

            $form->update($data);

            return $form;
        });

        $this->audit->log($request, 'complete', $form, "Completed {$form->form_no}, waiting for the employee to confirm", [
            ['field' => 'Completed', 'old' => null, 'new' => $this->stamp($form->completed_date, $form->completed_time)],
            ['field' => 'Action / Remarks', 'old' => null, 'new' => mb_strimwidth($remarks, 0, 300, '...')],
        ]);
        $this->notify('completed', $form);

        return $form;
    }

    // ---------- Employee ----------

    // "Yes, it's fixed"
    public function confirm(Request $request, ServiceRequest $sr): TaForm
    {
        $form = DB::transaction(function () use ($sr, $request) {
            $form = $this->lockFor($sr);

            if ($form->status !== 'for_confirmation') {
                abort(422, 'This request is not waiting for your confirmation.');
            }

            $data = [
                'status' => 'completed',
                'confirmed_at' => now(),
                'auto_confirmed' => false,
                'confirm_due_at' => null,
            ];

            // The TA paper form's "Confirmed by (End user)"
            if ($form->type === 'TA' && $request->user()->emp_id) {
                $data['confirmed_by_id'] = $request->user()->emp_id;
            }

            $form->update($data);

            return $form;
        });

        $this->audit->log($request, 'confirm', $form, "Employee confirmed {$form->form_no} as fixed");
        $this->notify('confirmed', $form);

        return $form;
    }

    // "Not yet": back to In progress, the clock keeps running
    public function reject(Request $request, ServiceRequest $sr, string $reason): TaForm
    {
        $form = DB::transaction(function () use ($sr, $request, $reason) {
            $form = $this->lockFor($sr);

            if ($form->status !== 'for_confirmation') {
                abort(422, 'This request is not waiting for your confirmation.');
            }

            $this->turnBack($form, 'rejected', $reason, $request->user()->id);

            return $form;
        });

        $this->audit->log($request, 'reject', $form, "Employee said {$form->form_no} is not fixed yet", [
            ['field' => 'Reason', 'old' => null, 'new' => mb_strimwidth($reason, 0, 300, '...')],
        ]);
        $this->notify('rejected', $form);

        return $form;
    }

    // After an automatic confirmation, within the allowed working days
    public function reportProblem(Request $request, ServiceRequest $sr, string $reason): TaForm
    {
        $form = DB::transaction(function () use ($sr, $request, $reason) {
            $form = $this->lockFor($sr);

            if (! $this->canReport($form)) {
                abort(422, 'This request can no longer be reopened. Please file a new request.');
            }

            $this->turnBack($form, 'reopened', $reason, $request->user()->id);

            return $form;
        });

        $this->audit->log($request, 'reopen', $form, "Employee reported a problem on {$form->form_no} after it was auto-confirmed", [
            ['field' => 'Reason', 'old' => null, 'new' => mb_strimwidth($reason, 0, 300, '...')],
        ]);
        $this->notify('reopened', $form);

        return $form;
    }

    public function canReport(TaForm $form): bool
    {
        return $form->status === 'completed'
            && $form->auto_confirmed
            && $form->report_until
            && now()->lt($form->report_until);
    }

    // ---------- Automatic ----------

    // Confirms every request whose wait is over. Cheap when there is nothing to do, so it runs on page loads
    // as well as from the scheduler (php artisan ta:auto-confirm).
    public function autoConfirmDue(): int
    {
        $ids = TaForm::where('status', 'for_confirmation')->where('confirm_due_at', '<=', now())->pluck('id');
        $done = 0;

        foreach ($ids as $id) {
            $form = DB::transaction(function () use ($id) {
                $form = TaForm::lockForUpdate()->find($id);

                if (! $form || $form->status !== 'for_confirmation' || ! $form->confirm_due_at || $form->confirm_due_at->gt(now())) {
                    return null; // answered in the meantime
                }

                $due = $form->confirm_due_at;
                $form->update([
                    'status' => 'completed',
                    'confirmed_at' => $due,
                    'auto_confirmed' => true,
                    'confirm_due_at' => null,
                    'report_until' => OfficeHours::addWorkingDays($due, (int) config('ta.report_problem_days'))->utc(),
                ]);

                return $form;
            });

            if ($form) {
                $done++;
                $this->audit->logSystem('auto_confirm', $form, "{$form->form_no} was confirmed automatically (no answer from the employee)");
                $this->notify('auto_confirmed', $form);
            }
        }

        return $done;
    }

    // ---------- Helpers ----------

    private function turnBack(TaForm $form, string $kind, string $reason, ?int $userId): void
    {
        TaFormReturn::create([
            'ta_form_id' => $form->id,
            'kind' => $kind,
            'reason' => $reason,
            'it_personnel_id' => $form->it_personnel_id,
            'completed_at' => $form->completed_date
                ? Carbon::parse(substr($form->completed_date, 0, 10) . ' ' . ($form->completed_time ?: '00:00'))
                : null,
            'returned_by' => $userId,
        ]);

        $form->update([
            'status' => 'in_progress',
            'completed_date' => null,
            'completed_time' => null,
            'confirm_due_at' => null,
            'confirmed_at' => null,
            'auto_confirmed' => false,
            'report_until' => null,
        ]);
    }

    // The request ICT is working on (not the old number of a converted one), locked against double clicks
    private function lockCurrent(TaForm $taForm): TaForm
    {
        $form = TaForm::lockForUpdate()->findOrFail($taForm->id);

        if ($form->reclassified_to_id) {
            abort(422, 'This request was reclassified. Use its new number instead.');
        }

        return $form;
    }

    // The TA / Corrective request made from an employee's request, as it is now, locked
    private function lockFor(ServiceRequest $sr): TaForm
    {
        if (! $sr->ta_form_id) {
            abort(422, 'ICT has not accepted this request yet.');
        }

        $current = TaForm::findOrFail($sr->ta_form_id)->latest();

        return TaForm::lockForUpdate()->findOrFail($current->id);
    }

    private function notify(string $action, TaForm $form): void
    {
        $sr = $form->originRequest();
        $requester = $this->people->byIds([$form->requesting_personnel_id])[$form->requesting_personnel_id]['name'] ?? null;

        RequestProgressChanged::notify($action, $form->form_no, optional($sr)->reference, $form->status, $sr->user_id ?? null, $requester);
    }

    private function stamp(?string $date, ?string $time): string
    {
        return Carbon::parse(substr((string) $date, 0, 10) . ' ' . ($time ?: '00:00'))->format('M j, Y g:i A');
    }
}
