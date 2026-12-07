<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServiceRequestsTable extends Migration
{
    public function up()
    {
        // Requests filed by employees outside ICT. ICT accepts one as a TA or Corrective request,
        // which creates the ta_forms row (with its form number) and links it here.
        Schema::create('service_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');              // HRIS users.id of who filed it
            $table->unsignedBigInteger('requesting_personnel_id'); // HRIS hris_main.id (users.emp_id)
            $table->unsignedBigInteger('division_id')->nullable();
            $table->unsignedBigInteger('section_id')->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('equipment')->nullable();
            $table->string('brand_model')->nullable();
            $table->text('complaint');
            $table->string('status', 12)->default('pending')->index(); // pending, accepted, cancelled
            $table->unsignedBigInteger('ta_form_id')->nullable()->index();
            $table->unsignedBigInteger('accepted_by')->nullable(); // HRIS users.id
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::table('ta_forms', function (Blueprint $table) {
            $table->unsignedBigInteger('service_request_id')->nullable()->after('priority')->index();
        });
    }

    public function down()
    {
        Schema::table('ta_forms', function (Blueprint $table) {
            $table->dropColumn('service_request_id');
        });

        Schema::dropIfExists('service_requests');
    }
}
