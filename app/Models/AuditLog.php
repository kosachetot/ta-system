<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null; // a log is written once and never changed

    protected $fillable = [
        'user_id', 'username', 'user_name', 'action', 'ta_form_id', 'form_no', 'form_type',
        'description', 'changes', 'ip_address',
    ];

    protected $casts = [
        'changes' => 'array',
    ];
}
