<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A Complete that the employee turned back: "Not yet" (rejected) or "Report a problem" after an auto-confirm (reopened)
class TaFormReturn extends Model
{
    protected $fillable = ['ta_form_id', 'kind', 'reason', 'it_personnel_id', 'completed_at', 'returned_by'];
}
