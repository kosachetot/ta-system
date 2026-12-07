<?php

namespace App\Http\Middleware;

use App\Services\UserRole;
use Closure;
use Illuminate\Http\Request;

// Lets only ICT staff through; other employees may only use their own requests
class EnsureIctStaff
{
    private $roles;

    public function __construct(UserRole $roles)
    {
        $this->roles = $roles;
    }

    public function handle(Request $request, Closure $next)
    {
        if (! $this->roles->isIct($request->user())) {
            return response()->json(['message' => 'This page is for ICT staff only.'], 403);
        }

        return $next($request);
    }
}
