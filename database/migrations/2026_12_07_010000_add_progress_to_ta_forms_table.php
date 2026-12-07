<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Progress of a TA / Corrective request:
// accepted -> in_progress (Start) -> for_confirmation (Complete) -> completed (employee confirms, or auto-confirmed)
class AddProgressToTaFormsTable extends Migration
{
    public function up()
    {
        Schema::table('ta_forms', function (Blueprint $table) {
            $table->string('status', 20)->default('accepted')->after('priority')->index();
            $table->timestamp('confirm_due_at')->nullable();  // auto-confirm time while "for_confirmation"
            $table->timestamp('confirmed_at')->nullable();
            $table->boolean('auto_confirmed')->default(false);
            $table->timestamp('report_until')->nullable();    // last moment to "Report a problem" after an auto-confirm
        });

        // Existing requests get the status their dates already show
        DB::table('ta_forms')->whereNotNull('completed_date')->update(['status' => 'completed']);
        DB::table('ta_forms')->whereNull('completed_date')->whereNotNull('action_taken_date')->update(['status' => 'in_progress']);

        // Each time the employee said "Not yet" or reported a problem after an auto-confirm.
        // Kept for the per-technician report: a Complete that was not really done leaves a trace here.
        Schema::create('ta_form_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ta_form_id')->index();
            $table->string('kind', 10);                         // rejected | reopened
            $table->text('reason');
            $table->unsignedBigInteger('it_personnel_id')->nullable()->index(); // HRIS hris_main.id at that time
            $table->dateTime('completed_at')->nullable();        // the Complete that was turned back (local time)
            $table->unsignedBigInteger('returned_by')->nullable(); // HRIS users.id of the employee
            $table->timestamps();
        });

        // A TA that ICT encodes itself (the user called or walked in) also gets a row here,
        // so it shows in the employee's My Requests and they can confirm it.
        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('source', 10)->default('employee')->after('type'); // employee | ict
        });
        DB::statement('ALTER TABLE service_requests MODIFY user_id BIGINT UNSIGNED NULL');
    }

    public function down()
    {
        DB::table('service_requests')->where('source', 'ict')->delete();
        DB::statement('ALTER TABLE service_requests MODIFY user_id BIGINT UNSIGNED NOT NULL');

        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::dropIfExists('ta_form_returns');

        Schema::table('ta_forms', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'confirm_due_at', 'confirmed_at', 'auto_confirmed', 'report_until']);
        });
    }
}
