<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

class PersonalAccessToken extends SanctumToken
{
    // Always keep tokens in the TA system's own database, never in HRIS.
    protected $connection = 'mysql';
}
