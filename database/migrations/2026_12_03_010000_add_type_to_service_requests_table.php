<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Kind of request an employee files: "ta" (Technical Assistance) for now.
// Later also "isrf" (Information System Request Form) and "isaf" (Information System Acceptance Form),
// each with its own details table. Existing requests are all Technical Assistance.
class AddTypeToServiceRequestsTable extends Migration
{
    public function up()
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('type', 10)->default('ta')->after('id')->index();
        });
    }

    public function down()
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn('type');
        });
    }
}
