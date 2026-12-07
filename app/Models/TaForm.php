<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaForm extends Model
{
    protected $fillable = [
        'type', 'priority', 'service_request_id', 'form_no', 'request_date', 'request_time', 'equipment', 'brand_model',
        'division_id', 'section_id', 'requesting_personnel_id', 'it_personnel_id',
        'complaint', 'action_remarks', 'findings',
        'action_taken_date', 'action_taken_time',
        'completed_date', 'completed_time',
        'confirmed_by_id', 'noted_by_id',
        'reclassified_from_id', 'reclassified_to_id',
        'status', 'confirm_due_at', 'confirmed_at', 'auto_confirmed', 'report_until',
    ];

    // accepted -> in_progress (Start) -> for_confirmation (Complete) -> completed (employee or auto-confirm)
    public const STATUSES = ['accepted', 'in_progress', 'for_confirmation', 'completed'];

    protected $casts = [
        'confirm_due_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'report_until' => 'datetime',
        'auto_confirmed' => 'boolean',
    ];

    public function returns()
    {
        return $this->hasMany(TaFormReturn::class);
    }

    // The request as it is now: a converted request continues as its new number
    public function latest(): self
    {
        $form = $this;
        while ($form->reclassified_to_id && ($next = self::find($form->reclassified_to_id))) {
            $form = $next;
        }

        return $form;
    }

    // The employee's request this came from. A converted request is followed back to its original.
    public function originRequest(): ?ServiceRequest
    {
        $form = $this;
        while (! $form->service_request_id && $form->reclassified_from_id && ($previous = self::find($form->reclassified_from_id))) {
            $form = $previous;
        }

        return $form->service_request_id ? ServiceRequest::find($form->service_request_id) : null;
    }

    public function reclassifiedTo()
    {
        return $this->belongsTo(TaForm::class, 'reclassified_to_id');
    }

    public function reclassifiedFrom()
    {
        return $this->belongsTo(TaForm::class, 'reclassified_from_id');
    }
}
