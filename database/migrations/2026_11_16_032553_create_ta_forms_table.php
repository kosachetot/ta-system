<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTaFormsTable extends Migration
{
    public function up()
    {
        Schema::create('ta_forms', function (Blueprint $table) {
            $table->id();
            $table->string('form_no', 12)->unique();
            $table->date('request_date');
            $table->time('request_time');
            $table->string('equipment')->nullable();
            // IDs point to the HRIS database, so no foreign key constraints here.
            $table->unsignedBigInteger('division_id');
            $table->unsignedBigInteger('requesting_personnel_id');
            $table->unsignedBigInteger('it_personnel_id');
            $table->text('complaint');
            $table->text('action_remarks')->nullable();
            $table->date('action_taken_date')->nullable();
            $table->time('action_taken_time')->nullable();
            $table->date('completed_date')->nullable();
            $table->time('completed_time')->nullable();
            $table->unsignedBigInteger('confirmed_by_id')->nullable();
            $table->unsignedBigInteger('noted_by_id')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('ta_forms');
    }
}
