<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A request filed by an employee outside ICT, waiting for ICT to accept it as a TA or Corrective request.
// source "ict": made by ICT itself for a TA it encoded (the user called or walked in), so the
// employee can follow and confirm it in My Requests too.
class ServiceRequest extends Model
{
    protected $fillable = [
        'type', 'source', 'user_id', 'requesting_personnel_id', 'division_id', 'section_id', 'priority',
        'equipment', 'brand_model', 'complaint', 'status', 'ta_form_id',
        'accepted_by', 'accepted_at', 'cancelled_at',
    ];

    // Kinds of request an employee can file. Only Technical Assistance is open for now;
    // ISRF and ISAF will be added here once their forms are ready.
    public const TYPES = ['ta'];

    protected $casts = [
        'accepted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected $appends = ['reference'];

    // "REQ-00012": the number the employee sees until ICT gives it a TA or Corrective number
    public function getReferenceAttribute(): string
    {
        return 'REQ-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function taForm()
    {
        return $this->belongsTo(TaForm::class);
    }

    public function attachments()
    {
        return $this->hasMany(ServiceRequestAttachment::class);
    }

    // What the app needs to list the photos (downloaded through /attachments/{id})
    public function attachmentList(): array
    {
        return $this->attachments
            ->map(fn ($a) => ['id' => $a->id, 'name' => $a->original_name, 'size' => $a->size])
            ->values()
            ->all();
    }
}
