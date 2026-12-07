<?php

namespace App\Http\Controllers;

use App\Services\EmployeeLookupService;
use App\Services\TaFormNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class LookupController extends Controller
{
    // HRIS hr_infos.section_id of the ICT unit. Set this once you know the number.
    private const ICT_SECTION_ID = 15;

    // Positions allowed in the "Noted by" dropdown (positions.position).
    private const NOTED_BY_POSITIONS = [
        'COMPUTER MAINTENANCE TECHNOLOGIST III',
        'COMPUTER MAINTENANCE TECHNOLOGIST II',
    ];

    public function divisions()
{
    return response()->json($this->divisionList());
}

    private function divisionList()
{
    return Cache::remember('lookup.divisions', now()->addMinutes(10), function () {
        return DB::connection('hris')
            ->table('divisions')
            ->select('id', 'office', 'description')
            ->orderBy('office')
            ->get();
    });
}

    // Units/sections for the Corrective form. office is the divisions.id the section belongs to.
    public function sections()
    {
        return response()->json($this->sectionList());
    }

    private function sectionList()
    {
        return Cache::remember('lookup.sections', now()->addMinutes(10), function () {
            return DB::connection('hris')
                ->table('sections')
                ->select('id', 'office', 'shortcode', 'station')
                ->orderBy('station')
                ->get();
        });
    }

    /**
     * scope=all   -> every employee (search with ?q=, max 50)
     * scope=ict   -> ICT unit employees only
     * scope=noted -> ICT unit employees with a "Noted by" position only
     */
 public function employees(Request $request)
{
    $scope = $request->query('scope', 'all');

    if (!in_array($scope, ['all', 'ict', 'noted'], true)) {
        $scope = 'all';
    }

    return response()->json($this->employeeList($scope));
}

    /**
     * Everything the TA and Corrective forms need, in one request instead of five.
     * The local server answers one request at a time, so separate calls queue up.
     * ?type=TA|CM sets which next number to show; ?edit=1 skips it.
     */
    public function formData(Request $request, TaFormNumberService $numbers)
    {
        $type = $request->query('type') === 'CM' ? 'CM' : 'TA';

        return response()->json([
            'form_no' => $request->boolean('edit') ? null : $numbers->peek($type),
            'divisions' => $type === 'TA' ? $this->divisionList() : [],
            'sections' => $type === 'CM' ? $this->sectionList() : [],
            'employees' => $this->employeeList('all'),
            'ict' => $this->employeeList('ict'),
            'noted' => $this->employeeList('noted'),
        ]);
    }

    private function employeeList(string $scope): array
{
    // New cache key (v5): each employee now also says whether their position makes requests High priority.
    $employees = Cache::remember("lookup.employees.v5.{$scope}", now()->addMinutes(10), function () use ($scope) {
        // Names only: hris_main holds sensitive personal data, so never select *.
        $query = DB::connection('hris')
            ->table('hris_main as m')
            ->select('m.id', 'm.sur_name', 'm.first_name', 'm.middle_name');

        if ($scope === 'all') {
            // hr_infos.emp_id = hris_main.id; only the current row is used, so old records do not mix in
            $query->leftJoin(EmployeeLookupService::currentInfoSubquery(), 'cur.emp_id', '=', 'm.id')
                ->leftJoin('hr_infos as h', 'h.id', '=', 'cur.id')
                ->leftJoin('positions as pos', 'pos.id', '=', 'h.position_id')
                ->addSelect('h.division_id', 'h.section_id', 'pos.position');
        }
        else {
            $query->join('hr_infos as h', 'h.emp_id', '=', 'm.id')
                ->leftJoin('positions as pos', 'pos.id', '=', 'h.position_id')
                ->addSelect('h.division_id', 'h.section_id', 'pos.position')
                ->where('h.section_id', self::ICT_SECTION_ID)
                ->where('h.emp_status', 1);

            if ($scope === 'noted') {
                $query->join('positions as p', 'p.id', '=', 'h.position_id')
                    ->whereIn('p.position', self::NOTED_BY_POSITIONS);
            }

            $query->distinct();
        }

        return $query
            ->orderBy('m.sur_name')
            ->orderBy('m.first_name')
            ->get()
            ->map(function ($e) {
                $middle = $e->middle_name ? ' ' . mb_substr($e->middle_name, 0, 1) . '.' : '';

                return [
                    'id' => $e->id,
                    'name' => trim("{$e->sur_name}, {$e->first_name}{$middle}"),
                    'division_id' => $e->division_id ? (int) $e->division_id : null,
                    'section_id' => $e->section_id ? (int) $e->section_id : null,
                    'high_priority' => EmployeeLookupService::isHighPriorityPosition($e->position),
                ];
            })
            ->all();
    });

    return $employees;
}
}
