<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class HrisUser extends Authenticatable
{
    use HasApiTokens;

    protected $connection = 'hris';
    protected $table = 'users';

    protected $hidden = ['password', 'remember_token', 'seckey'];
}
