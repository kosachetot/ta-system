<?php

namespace App\Http\Controllers;

use App\Models\HrisUser;
use App\Services\EmployeeLookupService;
use App\Services\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request, UserRole $roles, EmployeeLookupService $people)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = HrisUser::where('username', $credentials['username'])
            ->where('status', 'active')
            ->where('void', 0)
            ->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return response()->json(['message' => 'Invalid username or password.'], 422);
        }

        return response()->json([
            'token' => $user->createToken('ta-system')->plainTextToken,
            'user' => $this->profile($user, $roles, $people),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request, UserRole $roles, EmployeeLookupService $people)
    {
        return response()->json($this->profile($request->user(), $roles, $people));
    }

    // role: "ict" (full system) or "employee" (own requests only), from the user's current HRIS section
    private function profile(HrisUser $user, UserRole $roles, EmployeeLookupService $people): array
    {
        $person = $user->emp_id ? ($people->byIds([$user->emp_id])[$user->emp_id] ?? null) : null;

        return array_merge($user->only(['id', 'emp_id', 'username', 'email', 'level']), [
            'role' => $roles->role($user),
            // Lets the app offer the "View as employee" testing switch (local development only)
            'can_view_as_employee' => app()->environment('local') && $roles->isIctStaff($user),
            'full_name' => $person['full_name'] ?? null,
            'position' => $person['position'] ?? null,
        ]);
    }
}
