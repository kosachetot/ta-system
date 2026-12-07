<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StoreTaFormRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        // The current form does not send a type yet, so new requests default to TA.
        if ($this->isMethod('post') && ! $this->has('type')) {
            $this->merge(['type' => 'TA']);
        }

        // The Corrective form picks a Unit/Section; its division comes from sections.office.
        if ($this->filled('section_id') && ! $this->filled('division_id')) {
            $office = DB::connection('hris')->table('sections')->where('id', $this->input('section_id'))->value('office');

            if ($office) {
                $this->merge(['division_id' => (int) $office]);
            }
        }
    }

    // TA, CM or PM: from the request when creating, from the saved record when updating.
    private function formType(): ?string
    {
        return $this->isMethod('post') ? $this->input('type') : optional($this->route('taForm'))->type;
    }

    public function rules()
    {
        $rules = [
            'request_date' => ['required', 'date'],
            'request_time' => ['required', 'date_format:H:i'],
            'equipment' => ['nullable', 'string', 'max:255'],
            'brand_model' => ['nullable', 'string', 'max:255'],
            'division_id' => ['required', 'exists:hris.divisions,id'],
            'section_id' => [$this->formType() === 'CM' ? 'required' : 'nullable', 'exists:hris.sections,id'],
            'requesting_personnel_id' => ['required', 'exists:hris.hris_main,id'],
            // TODO: restrict to ICT staff once the HRIS columns are known.
            'it_personnel_id' => ['required', 'exists:hris.hris_main,id'],
            'complaint' => ['required', 'string'],
            'action_remarks' => ['nullable', 'string'],
            'findings' => ['nullable', 'string'],
            // No action taken / completed date and time here: only the Start and Complete buttons
            // set them, with the server's clock, and they cannot be edited (see RequestProgress).
            'confirmed_by_id' => ['nullable', 'exists:hris.hris_main,id'],
            // TODO: restrict to CMT-III and CMT-II once the HRIS columns are known.
            'noted_by_id' => ['nullable', 'exists:hris.hris_main,id'],
        ];

        // The type is chosen once, when the request is created. It cannot change afterwards.
        if ($this->isMethod('post')) {
            $rules['type'] = ['required', 'in:TA,CM,PM'];
            // Set when ICT accepts an employee's request through this form
            $rules['service_request_id'] = ['nullable', 'integer', 'exists:service_requests,id'];
        }

        return $rules;
    }

    // Things cannot be done before they were requested:
    // action taken and completion must not be earlier than the request, and completion not earlier than the action taken.
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return; // fix the basic format errors first
            }

            // A field this form does not send keeps its saved value
            $form = $this->route('taForm');
            $value = fn ($key) => $this->exists($key) ? $this->input($key) : optional($form)->{$key};

            $requested = [$value('request_date'), $value('request_time')];
            $actionTaken = [$value('action_taken_date'), $value('action_taken_time')];
            $completed = [$value('completed_date'), $value('completed_time')];

            $checks = [
                // [later, earlier, fields for the error, message]
                [$actionTaken, $requested, ['action_taken_date', 'action_taken_time'], 'The action taken cannot be earlier than the date and time requested'],
                [$completed, $requested, ['completed_date', 'completed_time'], 'The date and time accomplished cannot be earlier than the date and time requested'],
            ];

            // The Corrective form has no action taken date/time to compare with
            if ($this->formType() !== 'CM') {
                $checks[] = [$completed, $actionTaken, ['completed_date', 'completed_time'], 'The date and time completed cannot be earlier than the action taken'];
            }

            foreach ($checks as [$later, $earlier, $fields, $message]) {
                if ($this->isEarlier($later, $earlier)) {
                    $text = "{$message} ({$this->stamp($earlier)}).";

                    // The Start / Complete times are not on the form any more, so a request date moved
                    // past them is the field to fix
                    if (! collect($fields)->contains(fn ($f) => $this->exists($f))) {
                        $text = 'The date and time requested cannot be later than the ' . ($fields[0] === 'action_taken_date' ? 'Start' : 'Complete') . " ({$this->stamp($later)}).";
                        $fields = ['request_date', 'request_time'];
                    }

                    foreach ($fields as $field) {
                        if ($this->exists($field) && ! $validator->errors()->has($field)) {
                            $validator->errors()->add($field, $text);
                        }
                    }
                }
            }
        });
    }

    // True when $a (date, time) is earlier than $b. Times are compared only when both are known.
    private function isEarlier(array $a, array $b): bool
    {
        [$aDate, $aTime] = $a;
        [$bDate, $bTime] = $b;

        if (! $aDate || ! $bDate) {
            return false;
        }

        if ($aTime && $bTime) {
            return Carbon::parse("{$aDate} {$aTime}")->lt(Carbon::parse("{$bDate} {$bTime}"));
        }

        return Carbon::parse($aDate)->startOfDay()->lt(Carbon::parse($bDate)->startOfDay());
    }

    // "Nov 18, 2026 4:15 PM"
    private function stamp(array $at): string
    {
        [$date, $time] = $at;

        return Carbon::parse($date)->format('M j, Y') . ($time ? ' ' . Carbon::parse($time)->format('g:i A') : '');
    }

    public function messages()
    {
        return [
            'completed_date.required_with' => 'Please enter the date for this time.',
            'action_taken_date.required_with' => 'Please enter the date for this time.',
            'section_id.required' => 'Please select the Unit / Section.',
            // A section without sections.office leaves the division empty
            'division_id.required' => $this->filled('section_id')
                ? 'This Unit / Section has no division on record in HRIS. Please ask HR to update it.'
                : 'Please select the Division / Office.',
        ];
    }
}
