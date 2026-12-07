<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class EmployeeLookupService
{
    /**
     * Looks up employees in the HRIS database by id.
     * Returns [id => ['id', 'name', 'full_name', 'division_id']].
     */
    // One hr_infos row per employee: the newest active one (emp_status = 1), else the newest row.
    // Join it as "cur", then join hr_infos on h.id = cur.id to read that row's division and section.
    public static function currentInfoSubquery()
    {
        return DB::raw('(SELECT emp_id, COALESCE(MAX(CASE WHEN emp_status = 1 THEN id END), MAX(id)) AS id FROM hr_infos GROUP BY emp_id) as cur');
    }

    // Positions listed in config/ta.php make a request High priority
    public static function isHighPriorityPosition(?string $position): bool
    {
        return $position !== null
            && in_array(mb_strtoupper(trim($position)), config('ta.high_priority_positions', []), true);
    }

    // 'high' or 'normal', from the employee's current position
    public function priorityFor(?int $empId): string
    {
        if (! $empId) {
            return 'normal';
        }

        return ($this->byIds([$empId])[$empId]['high_priority'] ?? false) ? 'high' : 'normal';
    }

    public function byIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if (! $ids) {
            return [];
        }

        // Names only: hris_main holds sensitive personal data, so never select *.
        $rows = DB::connection('hris')
            ->table('hris_main as m')
            ->leftJoin(self::currentInfoSubquery(), 'cur.emp_id', '=', 'm.id')
            ->leftJoin('hr_infos as h', 'h.id', '=', 'cur.id')
            ->leftJoin('positions as pos', 'pos.id', '=', 'h.position_id')
            ->whereIn('m.id', $ids)
            ->select('m.id', 'm.sur_name', 'm.first_name', 'm.middle_name', 'h.division_id', 'h.section_id', 'pos.position')
            ->get();

        $people = [];

        foreach ($rows as $e) {
            $initial = $e->middle_name ? ' ' . mb_substr($e->middle_name, 0, 1) . '.' : '';

            $people[$e->id] = [
                'id' => $e->id,
                'name' => trim("{$e->sur_name}, {$e->first_name}{$initial}"), // same format as the dropdowns
                'full_name' => trim("{$e->first_name}{$initial} {$e->sur_name}"), // for printed forms
                'division_id' => $e->division_id ? (int) $e->division_id : null,
                'section_id' => $e->section_id ? (int) $e->section_id : null,
                'position' => $e->position,
                'high_priority' => self::isHighPriorityPosition($e->position),
            ];
        }

        return $people;
    }
}
