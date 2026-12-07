<?php

namespace App\Http\Controllers;

use App\Events\IncomingRequestsChanged;
use App\Models\AuditLog;
use App\Models\ServiceRequest;
use App\Models\TaForm;
use App\Services\AuditLogger;
use App\Services\EmployeeLookupService;
use App\Services\RequestProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// Requests of the logged-in employee: file, track, cancel (while still pending), and confirm that
// ICT really fixed the problem. Only their own, including TAs that ICT encoded for them.
class MyRequestController extends Controller
{
    private $progress;

    public function __construct(RequestProgress $progress)
    {
        $this->progress = $progress;
    }

    public function index(Request $request, EmployeeLookupService $people)
    {
        $this->progress->autoConfirmDue();

        $rows = $this->ownedBy($request)
            ->with('taForm', 'attachments')
            ->orderByDesc('id')
            ->paginate(15);

        $rows->setCollection($rows->getCollection()->map(fn ($sr) => $this->present($sr, $people)));

        return response()->json($rows);
    }

    public function store(Request $request, EmployeeLookupService $people, AuditLogger $audit)
    {
        $data = $request->validate([
            // Technical Assistance only for now; ISRF / ISAF are added to ServiceRequest::TYPES later
            'type' => ['nullable', Rule::in(ServiceRequest::TYPES)],
            'equipment' => ['nullable', 'string', 'max:255'],
            'brand_model' => ['nullable', 'string', 'max:255'],
            'complaint' => ['required', 'string', 'max:5000'],
            // Up to 3 photos, 5 MB each; checked by content, not just the file name
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'images.max' => 'You can attach up to 3 photos.',
            'images.*.max' => 'Each photo must be 5 MB or smaller.',
            'images.*.image' => 'Only photos (JPG, PNG or WebP) can be attached.',
            'images.*.mimes' => 'Only photos (JPG, PNG or WebP) can be attached.',
            'type.in' => 'This kind of request is not available yet.',
        ]);

        $data['type'] = $data['type'] ?? 'ta';

        $user = $request->user();

        if (! $user->emp_id) {
            return response()->json(['message' => 'Your account is not linked to an employee record. Please contact ICT.'], 422);
        }

        // Who, from which unit, and the priority come from HRIS, not from the form
        $person = $people->byIds([$user->emp_id])[$user->emp_id] ?? null;

        $images = $request->file('images', []);
        unset($data['images']);

        $sr = ServiceRequest::create(array_merge($data, [
            'user_id' => $user->id,
            'requesting_personnel_id' => $user->emp_id,
            'division_id' => $person['division_id'] ?? null,
            'section_id' => $person['section_id'] ?? null,
            'priority' => ($person['high_priority'] ?? false) ? 'high' : 'normal',
            'status' => 'pending',
        ]));

        foreach ($images as $image) {
            $sr->attachments()->create([
                'path' => $image->store("request-attachments/{$sr->id}"), // private disk, random file name
                'original_name' => mb_substr($image->getClientOriginalName(), 0, 255),
                'mime' => $image->getMimeType(),
                'size' => $image->getSize(),
            ]);
        }

        $audit->logServiceRequest($request, 'submit', $sr, "Submitted request {$sr->reference}", $audit->serviceRequestSnapshot($sr));

        IncomingRequestsChanged::notify('submitted', $sr->id); // ICT bell updates right away

        return response()->json($this->present($sr->load('taForm', 'attachments'), $people), 201);
    }

    public function show(Request $request, ServiceRequest $serviceRequest, EmployeeLookupService $people)
    {
        $this->ensureOwn($request, $serviceRequest);
        $this->progress->autoConfirmDue();

        return response()->json($this->present($serviceRequest->load('taForm'), $people));
    }

    public function cancel(Request $request, ServiceRequest $serviceRequest, AuditLogger $audit, EmployeeLookupService $people)
    {
        $this->ensureOwn($request, $serviceRequest);

        $sr = DB::transaction(function () use ($serviceRequest) {
            $sr = ServiceRequest::lockForUpdate()->findOrFail($serviceRequest->id); // ICT may be accepting it right now

            if ($sr->status !== 'pending') {
                abort(422, $sr->status === 'accepted'
                    ? 'ICT has already accepted this request, so it can no longer be cancelled.'
                    : 'This request was already cancelled.');
            }

            $sr->update(['status' => 'cancelled', 'cancelled_at' => now()]);

            return $sr;
        });

        $audit->logServiceRequest($request, 'cancel', $sr, "Cancelled request {$sr->reference}");

        IncomingRequestsChanged::notify('cancelled', $sr->id);

        return response()->json($this->present($sr->load('taForm'), $people));
    }

    // For the employee's bell: requests waiting for their answer, and the latest updates from ICT
    public function notifications(Request $request)
    {
        $this->progress->autoConfirmDue();

        $rows = $this->ownedBy($request)->whereNotNull('ta_form_id')->with('taForm')->get();

        // Each request's TA / Corrective forms (a converted one has two numbers)
        $formToRequest = [];
        $needsAnswer = [];
        foreach ($rows as $sr) {
            $form = $sr->taForm;
            while ($form) {
                $formToRequest[$form->id] = $sr;
                $next = $form->reclassified_to_id ? TaForm::find($form->reclassified_to_id) : null;

                if (! $next && $form->status === 'for_confirmation') {
                    $needsAnswer[] = [
                        'id' => $sr->id,
                        'form_no' => $form->form_no,
                        'equipment' => $sr->equipment,
                        'complaint' => $sr->complaint,
                        'confirm_due_at' => optional($form->confirm_due_at)->toIso8601String(),
                    ];
                }
                $form = $next;
            }
        }

        $texts = [
            'add' => fn ($l, $sr) => "ICT accepted your request {$sr->reference}" . ($sr->source === 'ict' ? " ({$l->form_no})" : " as {$l->form_no}"),
            'start' => fn ($l) => "ICT started working on {$l->form_no}",
            'complete' => fn ($l) => "ICT marked {$l->form_no} as done. Please check if it is fixed.",
            'auto_confirm' => fn ($l) => "{$l->form_no} was marked as fixed automatically",
        ];

        $updates = $formToRequest
            ? AuditLog::whereIn('ta_form_id', array_keys($formToRequest))
                ->whereIn('action', array_keys($texts))
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn ($l) => [
                    'id' => $l->id,
                    'request_id' => $formToRequest[$l->ta_form_id]->id,
                    'action' => $l->action,
                    'text' => $texts[$l->action]($l, $formToRequest[$l->ta_form_id]),
                    'at' => optional($l->created_at)->toIso8601String(),
                ])
                ->values()
            : [];

        return response()->json([
            'needs_answer' => $needsAnswer,
            'updates' => $updates,
        ]);
    }

    // "Yes, it's fixed"
    public function confirm(Request $request, ServiceRequest $serviceRequest, EmployeeLookupService $people)
    {
        $this->ensureOwn($request, $serviceRequest);
        $this->progress->autoConfirmDue(); // too late to answer once the wait is over

        $this->progress->confirm($request, $serviceRequest);

        return response()->json($this->present($serviceRequest->fresh()->load('taForm', 'attachments'), $people));
    }

    // "Not yet": back to ICT, with the reason
    public function reject(Request $request, ServiceRequest $serviceRequest, EmployeeLookupService $people)
    {
        $this->ensureOwn($request, $serviceRequest);
        $this->progress->autoConfirmDue();

        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']], [
            'reason.required' => 'Please tell ICT what is still wrong.',
        ]);

        $this->progress->reject($request, $serviceRequest, $data['reason']);

        return response()->json($this->present($serviceRequest->fresh()->load('taForm', 'attachments'), $people));
    }

    // "Report a problem" after an automatic confirmation
    public function reportProblem(Request $request, ServiceRequest $serviceRequest, EmployeeLookupService $people)
    {
        $this->ensureOwn($request, $serviceRequest);
        $this->progress->autoConfirmDue();

        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']], [
            'reason.required' => 'Please tell ICT what is still wrong.',
        ]);

        $this->progress->reportProblem($request, $serviceRequest, $data['reason']);

        return response()->json($this->present($serviceRequest->fresh()->load('taForm', 'attachments'), $people));
    }

    // Filed by this employee, or encoded by ICT for them
    private function ownedBy(Request $request)
    {
        $user = $request->user();

        return ServiceRequest::query()->where(function ($q) use ($user) {
            $q->where('user_id', $user->id);

            if ($user->emp_id) {
                $q->orWhere(fn ($ict) => $ict->where('source', 'ict')->where('requesting_personnel_id', $user->emp_id));
            }
        });
    }

    private function ensureOwn(Request $request, ServiceRequest $sr): void
    {
        $user = $request->user();
        $own = (int) $sr->user_id === (int) $user->id
            || ($sr->source === 'ict' && $user->emp_id && (int) $sr->requesting_personnel_id === (int) $user->emp_id);

        if (! $own) {
            abort(404);
        }
    }

    // What the employee sees: their request plus the progress of the TA / Corrective request made from it
    private function present(ServiceRequest $sr, EmployeeLookupService $people): array
    {
        // A converted request continues as its new number
        $form = $sr->taForm ? $sr->taForm->latest() : null;

        if ($sr->status === 'cancelled') {
            $status = 'cancelled';
        }
        elseif ($sr->status === 'pending' || ! $form) {
            $status = 'pending';
        }
        else {
            $status = $form->status; // accepted, in_progress, for_confirmation, completed
        }

        // Last time the employee turned it back, to show while ICT works on it again
        $lastReturn = $form && $status === 'in_progress'
            ? $form->returns()->latest('id')->first(['kind', 'reason', 'created_at'])
            : null;

        $itName = $form && $form->it_personnel_id
            ? ($people->byIds([$form->it_personnel_id])[$form->it_personnel_id]['full_name'] ?? null)
            : null;

        return [
            'id' => $sr->id,
            'type' => $sr->type,
            'reference' => $sr->reference,
            'status' => $status,
            'priority' => $sr->priority,
            'equipment' => $sr->equipment,
            'brand_model' => $sr->brand_model,
            'complaint' => $sr->complaint,
            'attachments' => $sr->attachmentList(),
            'submitted_at' => optional($sr->created_at)->toIso8601String(),
            'cancelled_at' => optional($sr->cancelled_at)->toIso8601String(),
            'accepted_at' => optional($sr->accepted_at)->toIso8601String(),
            // Filled in once ICT accepts it
            'form_no' => $form->form_no ?? null,
            'form_type' => $form->type ?? null,
            'it_personnel' => $itName,
            'action_remarks' => $form->action_remarks ?? null,
            'completed_date' => $form->completed_date ?? null,
            'completed_time' => $form->completed_time ?? null,
            'source' => $sr->source,
            'started_date' => $form->action_taken_date ?? null,
            'started_time' => $form->action_taken_time ?? null,
            // While "for_confirmation": until when the employee can answer before it confirms itself
            'confirm_due_at' => $form && $form->confirm_due_at ? $form->confirm_due_at->toIso8601String() : null,
            'auto_confirmed' => (bool) ($form->auto_confirmed ?? false),
            'confirmed_at' => $form && $form->confirmed_at ? $form->confirmed_at->toIso8601String() : null,
            // "Report a problem" stays until this moment after an auto-confirm
            'can_report' => $form ? $this->progress->canReport($form) : false,
            'report_until' => $form && $this->progress->canReport($form) ? $form->report_until->toIso8601String() : null,
            'last_return' => $lastReturn ? [
                'kind' => $lastReturn->kind,
                'reason' => $lastReturn->reason,
                'at' => $lastReturn->created_at->toIso8601String(),
            ] : null,
        ];
    }
}
