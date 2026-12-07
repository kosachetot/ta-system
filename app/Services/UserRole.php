<?php

namespace App\Services;

// Whether a logged-in HRIS user is ICT staff (current HRIS section = the ICT unit) or another employee
class UserRole
{
    private $people;
    private $cache = [];

    public function __construct(EmployeeLookupService $people)
    {
        $this->people = $people;
    }

    public function isIct($user): bool
    {
        return $this->isIctStaff($user) && ! $this->viewingAsEmployee();
    }

    public function role($user): string
    {
        return $this->isIct($user) ? 'ict' : 'employee';
    }

    // The real answer from HRIS, ignoring the testing switch below
    public function isIctStaff($user): bool
    {
        if (! $user || ! $user->emp_id) {
            return false;
        }

        if (! array_key_exists($user->emp_id, $this->cache)) {
            $person = $this->people->byIds([$user->emp_id])[$user->emp_id] ?? null;
            $this->cache[$user->emp_id] = $person && (int) $person['section_id'] === (int) config('ta.ict_section_id');
        }

        return $this->cache[$user->emp_id];
    }

    // Testing only: an ICT account can try the employee side by sending "X-View-As: employee".
    // Works only when APP_ENV=local, so it does nothing on the real server.
    // It can only take rights away (ICT -> employee), never give them.
    private function viewingAsEmployee(): bool
    {
        return app()->environment('local') && request()->header('X-View-As') === 'employee';
    }
}
