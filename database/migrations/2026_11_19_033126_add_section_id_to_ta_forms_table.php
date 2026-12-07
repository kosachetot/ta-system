<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSectionIdToTaFormsTable extends Migration
{
    public function up()
    {
        Schema::table('ta_forms', function (Blueprint $table) {
            // HRIS sections.id: the Unit/Section on the Corrective form. division_id is filled from sections.office.
            $table->unsignedBigInteger('section_id')->nullable()->after('division_id');
        });
    }

    public function down()
    {
        Schema::table('ta_forms', function (Blueprint $table) {
            $table->dropColumn('section_id');
        });
    }
}
