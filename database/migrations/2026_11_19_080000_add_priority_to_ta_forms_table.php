<?php

use App\Services\EmployeeLookupService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddPriorityToTaFormsTable extends Migration
{
    public function up()
    {
        Schema::table('ta_forms', function (Blueprint $table) {
            $table->string('priority', 10)->default('normal')->after('type')->index(); // high or normal
        });

        // Existing requests get the priority of their requesting personnel's current position
        $people = app(EmployeeLookupService::class);
        $ids = DB::table('ta_forms')->whereNotNull('requesting_personnel_id')->distinct()->pluck('requesting_personnel_id')->all();
        $found = $people->byIds($ids);
        $high = array_keys(array_filter($found, fn ($p) => $p['high_priority']));

        if ($high) {
            DB::table('ta_forms')->whereIn('requesting_personnel_id', $high)->update(['priority' => 'high']);
        }
    }

    public function down()
    {
        Schema::table('ta_forms', function (Blueprint $table) {
            $table->dropColumn('priority');
        });
    }
}
