<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTaFormSequencesTable extends Migration
{
    public function up()
    {
        Schema::create('ta_form_sequences', function (Blueprint $table) {
            $table->string('period', 7)->primary(); // e.g. 2026-11
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down()
    {
        Schema::dropIfExists('ta_form_sequences');
    }
}
