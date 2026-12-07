<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddTypeAndLinksToTaFormsTable extends Migration
{
    public function up()
    {
        Schema::table('ta_forms', function (Blueprint $table) {
            $table->string('type', 2)->default('TA')->after('id')->index(); // TA, CM, PM
            $table->string('brand_model')->nullable()->after('equipment');
            $table->text('findings')->nullable()->after('action_remarks');
            $table->unsignedBigInteger('reclassified_from_id')->nullable();
            $table->unsignedBigInteger('reclassified_to_id')->nullable();
        });

        // Room for numbers such as CM-2026-11-0001 (15 characters)
        DB::statement('ALTER TABLE ta_forms MODIFY form_no VARCHAR(20) NOT NULL');

        // One number series per type. Existing rows belong to TA.
        DB::statement("ALTER TABLE ta_form_sequences ADD COLUMN type VARCHAR(2) NOT NULL DEFAULT 'TA' FIRST, DROP PRIMARY KEY, ADD PRIMARY KEY (type, period)");
    }

    public function down()
    {
        DB::statement('ALTER TABLE ta_form_sequences DROP PRIMARY KEY, DROP COLUMN type, ADD PRIMARY KEY (period)');
        DB::statement('ALTER TABLE ta_forms MODIFY form_no VARCHAR(12) NOT NULL');

        Schema::table('ta_forms', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn(['type', 'brand_model', 'findings', 'reclassified_from_id', 'reclassified_to_id']);
        });
    }
}
