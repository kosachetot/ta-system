<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ServiceRequest;
use App\Models\TaForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Writes the audit trail for TA and Corrective requests.
class AuditLogger
{
    // Fields shown in the trail, with the label used on the forms
    private const LABELS = [
        'request_date' => 'Date requested',
        'request_time' => 'Time requested',
        'equipment' => 'Equipment',
        'brand_model' => 'Brand / Model',
        'division_id' => 'Division / Office',
        'section_id' => 'Unit / Section',
        'requesting_personnel_id' => 'Requesting personnel',
        'it_personnel_id' => 'ICT personnel',
        'complaint' => 'Complaint',
        'action_remarks' => 'Action / Remarks',
        'findings' => 'Findings / Recommendation',
        'action_taken_date' => 'Action taken date',
        'action_taken_time' => 'Action taken time',
        'completed_date' => 'Completed date',
        'completed_time' => 'Completed time',
        'confirmed_by_id' => 'Confirmed by',
        'noted_by_id' => 'Noted by',
    ];

    private const PEOPLE = ['requesting_personnel_id', 'it_personnel_id', 'confirmed_by_id', 'noted_by_id'];

    private $people;

    public function __construct(EmployeeLookupService $people)
    {
        $this->people = $people;
    }

    public function log(Request $request, string $action, TaForm $form, string $description, ?array $changes = null): void
    {
        $this->write($request, [
            'action' => $action,
            'ta_form_id' => $form->id,
            'form_no' => $form->form_no,
            'form_type' => $form->type,
            'description' => $description,
            'changes' => $changes ?: null,
        ]);
    }

    // For an employee's request that has no TA / Corrective number yet ("submit", "cancel")
    public function logServiceRequest(Request $request, string $action, ServiceRequest $sr, string $description, ?array $changes = null): void
    {
        $this->write($request, [
            'action' => $action,
            'form_no' => $sr->reference,
            'description' => $description,
            'changes' => $changes ?: null,
        ]);
    }

    // Main details of an employee's request, for its "submit" log
    public function serviceRequestSnapshot(ServiceRequest $sr): array
    {
        $form = new TaForm($sr->only(['requesting_personnel_id', 'equipment', 'complaint']));

        return $this->snapshot($form);
    }

    // Something the system did on its own, with nobody logged in (e.g. an automatic confirmation)
    public function logSystem(string $action, TaForm $form, string $description, ?array $changes = null): void
    {
        AuditLog::create([
            'user_id' => null,
            'username' => null,
            'user_name' => 'System',
            'ip_address' => null,
            'action' => $action,
            'ta_form_id' => $form->id,
            'form_no' => $form->form_no,
            'form_type' => $form->type,
            'description' => $description,
            'changes' => $changes ?: null,
        ]);
    }

    private function write(Request $request, array $entry): void
    {
        $user = $request->user();
        $name = null;

        if ($user && $user->emp_id) {
            $name = $this->people->byIds([$user->emp_id])[$user->emp_id]['full_name'] ?? null;
        }

        AuditLog::create(array_merge([
            'user_id' => $user->id ?? null,
            'username' => $user->username ?? null,
            'user_name' => $name ?: ($user->username ?? null),
            'ip_address' => $request->ip(),
        ], $entry));
    }

    // The values of an edit that really changed, as readable text: [{field, old, new}]
    public function diff(array $before, array $after): array
    {
        $changes = [];

        foreach (self::LABELS as $field => $label) {
            if (! array_key_exists($field, $after)) {
                continue; // not on this form, so not touched
            }

            $old = $this->normalize($field, $before[$field] ?? null);
            $new = $this->normalize($field, $after[$field]);

            if ($old !== $new) {
                $changes[] = ['field' => $field, 'label' => $label, 'old' => $old, 'new' => $new];
            }
        }

        return $this->readable($changes);
    }

    // Main details of a request, for "add" and "delete" logs
    public function snapshot(TaForm $form): array
    {
        $rows = [];

        foreach (['requesting_personnel_id', 'equipment', 'complaint', 'it_personnel_id'] as $field) {
            $value = $this->normalize($field, $form->{$field});

            if ($value !== null) {
                $rows[] = ['field' => $field, 'label' => self::LABELS[$field], 'old' => null, 'new' => $value];
            }
        }

        return $this->readable($rows);
    }

    // Same value written differently ("10:01:00" vs "10:01", "" vs null) is not a change
    private function normalize(string $field, $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);

        if (str_ends_with($field, '_time')) {
            return substr($value, 0, 5);
        }

        if (str_ends_with($field, '_date')) {
            return substr($value, 0, 10);
        }

        return $value;
    }

    // Turns ids into names so the trail can be read without looking anything up
    private function readable(array $changes): array
    {
        $personIds = [];
        foreach ($changes as $c) {
            if (in_array($c['field'], self::PEOPLE, true)) {
                $personIds[] = $c['old'];
                $personIds[] = $c['new'];
            }
        }
        $names = $this->people->byIds(array_filter($personIds));

        $lookup = function ($field, $value) use ($names) {
            if ($value === null) {
                return null;
            }

            if (in_array($field, self::PEOPLE, true)) {
                return $names[$value]['full_name'] ?? "Employee #{$value}";
            }

            if ($field === 'division_id') {
                return DB::connection('hris')->table('divisions')->where('id', $value)->value('description') ?? "Division #{$value}";
            }

            if ($field === 'section_id') {
                return DB::connection('hris')->table('sections')->where('id', $value)->value('station') ?? "Section #{$value}";
            }

            return mb_strimwidth($value, 0, 300, '...');
        };

        return array_map(fn ($c) => [
            'field' => $c['label'],
            'old' => $lookup($c['field'], $c['old']),
            'new' => $lookup($c['field'], $c['new']),
        ], $changes);
    }
}
