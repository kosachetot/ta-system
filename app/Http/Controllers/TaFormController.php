<?php

namespace App\Http\Controllers;

use App\Events\IncomingRequestsChanged;
use App\Events\RequestProgressChanged;
use App\Http\Requests\StoreTaFormRequest;
use App\Models\ServiceRequest;
use App\Models\TaForm;
use App\Services\AuditLogger;
use App\Services\EmployeeLookupService;
use App\Services\RequestProgress;
use App\Services\TaFormNumberService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TaFormController extends Controller
{
    public function index(Request $request, RequestProgress $progress)
    {
        $progress->autoConfirmDue();

        $forms = TaForm::query()
            ->with(['reclassifiedTo:id,form_no,type', 'reclassifiedFrom:id,form_no,type'])
            ->withCount('returns') // times the employee turned a Complete back
            ->when($request->type, fn ($query, $type) => $query->where('type', $type))
            ->when(in_array($request->priority, ['high', 'normal'], true), fn ($query) => $query->where('priority', $request->priority))
            ->when($request->q, function ($query, $term) {
                $query->where(function ($sub) use ($term) {
                    $sub->where('form_no', 'like', "%{$term}%")
                        ->orWhere('equipment', 'like', "%{$term}%")
                        ->orWhere('complaint', 'like', "%{$term}%");
                });
            })
            // High priority first (a reclassified original is done, so it is not counted), then newest first
            ->orderByRaw("CASE WHEN priority = 'high' AND reclassified_to_id IS NULL THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->paginate(15);

        return response()->json($forms);
    }

    public function nextNumber(Request $request, TaFormNumberService $numbers)
    {
        $type = in_array($request->query('type'), ['TA', 'CM', 'PM']) ? $request->query('type') : 'TA';

        return response()->json(['form_no' => $numbers->peek($type)]);
    }

    public function store(StoreTaFormRequest $request, TaFormNumberService $numbers, AuditLogger $audit, EmployeeLookupService $people)
    {
        $form = DB::transaction(function () use ($request, $numbers, $people) {
            $data = $request->validated();

            // Accepting an employee's request: it must still be pending (locked, so two ICT staff cannot both accept it)
            $sr = null;
            if (! empty($data['service_request_id'])) {
                $sr = ServiceRequest::lockForUpdate()->findOrFail($data['service_request_id']);

                if ($sr->status !== 'pending') {
                    abort(422, $sr->status === 'accepted'
                        ? 'This request was already accepted by another ICT staff.'
                        : 'This request was cancelled by the employee.');
                }

                // What the employee filed cannot be changed here: requester, unit, equipment and complaint
                // come from their request. The unit stays as chosen only if HRIS had none for them.
                $data['requesting_personnel_id'] = $sr->requesting_personnel_id;
                $data['equipment'] = $sr->equipment;

                // Requested = when the employee filed it, not a time typed on the form
                $filed = $sr->created_at->copy()->setTimezone(config('ta.timezone'));
                $data['request_date'] = $filed->toDateString();
                $data['request_time'] = $filed->format('H:i');
                $data['complaint'] = $sr->complaint;

                if ($sr->division_id) {
                    $data['division_id'] = $sr->division_id;
                }

                if ($data['type'] === 'CM') {
                    $data['brand_model'] = $sr->brand_model;

                    if ($sr->section_id) {
                        $data['section_id'] = $sr->section_id;
                    }
                }
            }

            // A new request is handled by the ICT staff who encodes it
            if ($request->user()->emp_id) {
                $data['it_personnel_id'] = $request->user()->emp_id;
            }

            $form = TaForm::create(array_merge(
                $data,
                [
                    'status' => 'accepted', // set here so the saved model has it (the column default is not read back)
                    'form_no' => $numbers->next($data['type']), // never taken from user input
                    'priority' => $people->priorityFor($data['requesting_personnel_id']), // from the person's position
                ]
            ));

            if ($sr) {
                $sr->update([
                    'status' => 'accepted',
                    'ta_form_id' => $form->id,
                    'accepted_by' => $request->user()->id,
                    'accepted_at' => now(),
                ]);
            }
            else {
                // Encoded by ICT (the user called or walked in): it still shows in the employee's
                // My Requests, so they can confirm it once it is done
                $sr = ServiceRequest::create(array_merge($this->ictRequestFields($form), [
                    'type' => 'ta',
                    'source' => 'ict',
                    'status' => 'accepted',
                    'ta_form_id' => $form->id,
                    'accepted_by' => $request->user()->id,
                    'accepted_at' => now(),
                ]));
                $form->update(['service_request_id' => $sr->id]);
            }

            return $form;
        });

        $fromEmployee = ! empty($request->validated()['service_request_id']);
        $from = $fromEmployee ? ' from employee request REQ-' . str_pad((string) $form->service_request_id, 5, '0', STR_PAD_LEFT) : '';
        $audit->log($request, 'add', $form, "Added {$this->typeName($form->type)} request {$form->form_no}{$from}", $audit->snapshot($form));

        if ($fromEmployee) {
            IncomingRequestsChanged::notify('accepted', (int) $form->service_request_id); // gone from the other ICT staff's bell
        }

        // The employee's My Requests and bell update right away (also for a TA that ICT encoded for them)
        $owner = ServiceRequest::find($form->service_request_id);
        if ($owner) {
            RequestProgressChanged::notify('accepted', $form->form_no, $owner->reference, $form->status ?? 'accepted', $owner->user_id);
        }

        return response()->json($form, 201);
    }

    // Returns the request together with the {id, name, division_id} of each person, for the edit form.
    public function show(TaForm $taForm, EmployeeLookupService $people, RequestProgress $progress)
    {
        $progress->autoConfirmDue();
        $taForm->refresh();
        $taForm->load(['reclassifiedTo:id,form_no,type', 'reclassifiedFrom:id,form_no,type']);
        $origin = $taForm->originRequest();

        $found = $people->byIds($this->personIds($taForm));

        return response()->json(array_merge($taForm->toArray(), [
            'requesting_personnel' => $found[$taForm->requesting_personnel_id] ?? null,
            'it_personnel' => $found[$taForm->it_personnel_id] ?? null,
            'confirmed_by' => $found[$taForm->confirmed_by_id] ?? null,
            'noted_by' => $found[$taForm->noted_by_id] ?? null,
            // Names for the View dialog
            'division_name' => $taForm->division_id ? DB::connection('hris')->table('divisions')->where('id', $taForm->division_id)->value('description') : null,
            'section_name' => $taForm->section_id ? DB::connection('hris')->table('sections')->where('id', $taForm->section_id)->value('station') : null,
            // Photos from the employee's request, if it came from one
            'attachments' => $origin ? $origin->load('attachments')->attachmentList() : [],
            'from_employee_request' => $origin && $origin->source === 'employee' ? $origin->reference : null,
            // Each "Not yet" / "Report a problem" from the employee
            'returns' => $taForm->returns()->orderBy('id')->get(['kind', 'reason', 'completed_at', 'created_at']),
        ]));
    }

    public function update(StoreTaFormRequest $request, TaForm $taForm, AuditLogger $audit, EmployeeLookupService $people)
    {
        if ($taForm->reclassified_to_id) {
            return response()->json(['message' => 'This request was reclassified and can no longer be edited.'], 422);
        }

        // form_no and type are not in the validated data, so they can never be changed.
        // Nor are the Start and Complete times: only the Start and Complete buttons set them.
        $data = $request->validated();

        // Requested = when the employee filed it; it cannot be edited afterwards
        $origin = $taForm->originRequest();
        if ($origin && $origin->source === 'employee') {
            unset($data['request_date'], $data['request_time']);
        }

        $changes = $audit->diff($taForm->getAttributes(), $data);

        // The priority follows the requesting personnel; it is set again only when that person changes
        if ((int) $data['requesting_personnel_id'] !== (int) $taForm->requesting_personnel_id) {
            $data['priority'] = $people->priorityFor($data['requesting_personnel_id']);
        }

        $taForm->update($data);

        // Keep what the employee sees in My Requests in step with an ICT-encoded request
        if ($origin && $origin->source === 'ict' && (int) $origin->ta_form_id === (int) $taForm->id) {
            $origin->update($this->ictRequestFields($taForm));
        }

        // Saving without changing anything is not worth a log entry
        if ($changes) {
            $audit->log($request, 'edit', $taForm, "Edited {$taForm->form_no} (" . count($changes) . ' field' . (count($changes) > 1 ? 's' : '') . ')', $changes);
        }

        return response()->json($taForm);
    }

    public function destroy(Request $request, TaForm $taForm, AuditLogger $audit)
    {
        // Requests that are part of a conversion stay on record so the reference numbers remain traceable.
        if ($taForm->reclassified_to_id || $taForm->reclassified_from_id) {
            return response()->json(['message' => 'This request is linked to a reclassification and cannot be deleted.'], 422);
        }

        $snapshot = $audit->snapshot($taForm);
        $taForm->delete();

        // The employee's request it came from goes back to the incoming list instead of pointing at nothing
        if ($taForm->service_request_id) {
            // An ICT-encoded request has no employee request to go back to
            ServiceRequest::where('id', $taForm->service_request_id)->where('source', 'ict')->delete();

            $reopened = ServiceRequest::where('id', $taForm->service_request_id)
                ->where('ta_form_id', $taForm->id)
                ->update(['status' => 'pending', 'ta_form_id' => null, 'accepted_by' => null, 'accepted_at' => null]);

            if ($reopened) {
                IncomingRequestsChanged::notify('reopened', (int) $taForm->service_request_id);
            }
        }

        $audit->log($request, 'delete', $taForm, "Deleted {$this->typeName($taForm->type)} request {$taForm->form_no}", $snapshot);

        return response()->noContent();
    }

    // Reclassifies a request: TA becomes a new Corrective (CM) request, CM becomes a new TA request.
    // The original is kept, marked as reclassified, so its number stays traceable.
    public function convert(Request $request, TaForm $taForm, TaFormNumberService $numbers, AuditLogger $audit)
    {
        $copy = DB::transaction(function () use ($taForm, $numbers) {
            $source = TaForm::lockForUpdate()->findOrFail($taForm->id); // blocks a double click

            if (! in_array($source->type, ['TA', 'CM'], true)) {
                abort(422, 'Only TA and Corrective requests can be converted.');
            }

            if ($source->reclassified_to_id) {
                abort(422, 'This request was already converted.');
            }

            $target = $source->type === 'TA' ? 'CM' : 'TA';

            // Fields both forms share
            $fields = [
                'request_date', 'request_time', 'equipment', 'division_id', 'section_id',
                'requesting_personnel_id', 'it_personnel_id',
                'complaint', 'action_remarks',
                'action_taken_date', 'action_taken_time',
                'completed_date', 'completed_time',
                'noted_by_id',
                // Progress carries on under the new number
                'status', 'confirm_due_at', 'confirmed_at', 'auto_confirmed', 'report_until',
            ];

            // Brand/Model and Findings exist only on the Corrective form; Confirmed by only on the TA form.
            $fields[] = $target === 'CM' ? 'brand_model' : 'confirmed_by_id';
            if ($target === 'CM') {
                $fields[] = 'findings';
            }

            $extra = [];

            // The TA form's "Confirmed by End user": kept if it was carried over, else the requesting personnel
            if ($target === 'TA') {
                $extra['confirmed_by_id'] = $source->confirmed_by_id ?: $source->requesting_personnel_id;
            }

            $new = TaForm::create(array_merge(
                $source->only($fields),
                $extra,
                [
                    'type' => $target,
                    'priority' => $source->priority,
                    'form_no' => $numbers->next($target),
                    'reclassified_from_id' => $source->id,
                ]
            ));

            $source->update(['reclassified_to_id' => $new->id]);

            return $new;
        });

        $audit->log(
            $request,
            'convert',
            $taForm,
            "Converted {$this->typeName($taForm->type)} {$taForm->form_no} to {$this->typeName($copy->type)} {$copy->form_no}",
            [['field' => 'Request type', 'old' => "{$taForm->type} {$taForm->form_no}", 'new' => "{$copy->type} {$copy->form_no}"]]
        );

        return response()->json($copy, 201);
    }

    // Start: the server records the action taken date and time
    public function start(Request $request, TaForm $taForm, RequestProgress $progress)
    {
        return response()->json($progress->start($request, $taForm));
    }

    // Complete: the server records the completed date and time; the employee is then asked to confirm
    public function complete(Request $request, TaForm $taForm, RequestProgress $progress)
    {
        $data = $request->validate([
            'action_remarks' => ['required', 'string', 'max:5000'],
            'findings' => ['nullable', 'string', 'max:5000'],
        ], [
            'action_remarks.required' => 'Please write what was done.',
        ]);

        return response()->json($progress->complete($request, $taForm, $data['action_remarks'], $data['findings'] ?? null));
    }

    // Prints the request as a PDF. Corrective follows the CHD12-ICT-SOP02-Form1 paper, on one 8.5 x 6.5 in page.
    public function pdf(TaForm $taForm, EmployeeLookupService $people)
    {
        $taForm->load(['reclassifiedFrom:id,form_no,type', 'reclassifiedTo:id,form_no,type']);

        $found = $people->byIds($this->personIds($taForm));
        $division = DB::connection('hris')->table('divisions')->where('id', $taForm->division_id)->value('description');

        // The Corrective form prints the Unit/Section; older requests without one fall back to the division.
        if ($taForm->type === 'CM' && $taForm->section_id) {
            $division = DB::connection('hris')->table('sections')->where('id', $taForm->section_id)->value('station') ?: $division;
        }

        $isCm = $taForm->type === 'CM';
        $name = fn ($id) => $found[$id]['full_name'] ?? '';

        $data = [
            'logo' => public_path('images/doh-logo.png'),
            'formNo' => $taForm->form_no,
            'requesting' => $name($taForm->requesting_personnel_id),
            'division' => $division,
            'equipment' => $taForm->equipment,
            'brandModel' => $taForm->brand_model,
            // Line caps keep the form on a single 8.5 x 6.5 in page.
            // The TA paper form has 3 lines for each, the last one at 90 %
            'complaint' => $isCm ? $this->ruled($taForm->complaint, 4, 5, 38) : $this->ruled($taForm->complaint, 3, 4, 90),
            'actionTaken' => $isCm ? $this->ruled($taForm->action_remarks, 4, 5, 38) : $this->ruled($taForm->action_remarks, 3, 4, 90),
            // Second header logo of the TA form; shown only once the image is added
            'regionLogo' => file_exists(public_path('images/chd12-logo.png')) ? public_path('images/chd12-logo.png') : null,
            'requestDate' => $this->stamp($taForm->request_date),
            'requestTime' => $taForm->request_time ? Carbon::parse($taForm->request_time)->format('g:i A') : '',
            'actionDate' => $this->stamp($taForm->action_taken_date),
            'actionTime' => $taForm->action_taken_time ? Carbon::parse($taForm->action_taken_time)->format('g:i A') : '',
            'completedDate' => $this->stamp($taForm->completed_date),
            'completedTime' => $taForm->completed_time ? Carbon::parse($taForm->completed_time)->format('g:i A') : '',
            'findings' => $this->ruled($taForm->findings, 3, 4, 78),
            'requestedAt' => $this->stamp($taForm->request_date, $taForm->request_time),
            'actionTakenAt' => $this->stamp($taForm->action_taken_date, $taForm->action_taken_time),
            'completedAt' => $this->stamp($taForm->completed_date, $taForm->completed_time),
            'accomplished' => $this->stamp($taForm->completed_date, $taForm->completed_time),
            'itPersonnel' => $name($taForm->it_personnel_id),
            'confirmedBy' => $name($taForm->confirmed_by_id),
            'notedBy' => $name($taForm->noted_by_id),
            'convertedFrom' => $taForm->reclassifiedFrom ? "Converted from {$taForm->reclassifiedFrom->type} {$taForm->reclassifiedFrom->form_no}" : '',
            // On the original of a reclassified request, e.g. "Converted to CM-2026-11-0001"
            'convertedTo' => $taForm->reclassifiedTo ? "Converted to {$taForm->reclassifiedTo->form_no}" : '',
        ];

        return Pdf::loadView($isCm ? 'pdf.cm-form' : 'pdf.ta-form', $data)
            ->setPaper([0, 0, 612, 468]) // 8.5 x 6.5 in (width x height)
            ->stream("{$taForm->form_no}.pdf");
    }

    // The employee-side row of an ICT-encoded request: who it is for, so it shows in their My Requests
    private function ictRequestFields(TaForm $form): array
    {
        return [
            'user_id' => DB::connection('hris')->table('users')->where('emp_id', $form->requesting_personnel_id)->value('id'),
            'requesting_personnel_id' => $form->requesting_personnel_id,
            'division_id' => $form->division_id,
            'section_id' => $form->section_id,
            'priority' => $form->priority,
            'equipment' => $form->equipment,
            'brand_model' => $form->brand_model,
            'complaint' => $form->complaint,
        ];
    }

    private function typeName(?string $type): string
    {
        return ['TA' => 'TA', 'CM' => 'Corrective', 'PM' => 'Preventive'][$type] ?? (string) $type;
    }

    private function personIds(TaForm $form): array
    {
        return [$form->requesting_personnel_id, $form->it_personnel_id, $form->confirmed_by_id, $form->noted_by_id];
    }

    // "November 18, 2026 | 4:15 PM", or just the date when there is no time. Empty when nothing is filled in.
    private function stamp(?string $date, ?string $time = null): string
    {
        if (! $date) {
            return '';
        }

        $text = Carbon::parse($date)->format('F j, Y');

        return $time ? $text . ' | ' . Carbon::parse($time)->format('g:i A') : $text;
    }

    // Text on ruled lines like the paper form. Short text still gets $minLines empty lines;
    // text longer than $maxLines is cut off with "..." so the form stays on one page.
    // An empty last line is drawn $lastWidth % wide, like the paper form.
    private function ruled(?string $text, int $minLines, int $maxLines, int $lastWidth = 100): string
    {
        $lines = [];

        foreach (preg_split('/\R/', trim((string) $text)) as $paragraph) {
            foreach (explode("\n", wordwrap($paragraph, 105, "\n", true)) as $line) {
                $lines[] = $line;
            }
        }

        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = rtrim(mb_substr($lines[$maxLines - 1], 0, 100)) . '...';
        }

        while (count($lines) < $minLines) {
            $lines[] = '';
        }

        $last = count($lines) - 1;

        return implode('', array_map(
            fn ($line, $i) => $line === ''
                ? '<div class="line"' . ($i === $last ? " style=\"width: {$lastWidth}%;\"" : '') . '>&nbsp;</div>'
                : '<div class="line">' . e($line) . '</div>',
            $lines,
            array_keys($lines)
        ));
    }
}
