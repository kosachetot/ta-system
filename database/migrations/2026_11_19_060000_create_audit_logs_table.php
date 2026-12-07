<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAuditLogsTable extends Migration
{
    public function up()
    {
        // Who added, edited, converted or deleted a request, and what changed.
        // Names and form numbers are copied in, so a log stays readable after the request is deleted.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable(); // HRIS users.id
            $table->string('username')->nullable();
            $table->string('user_name')->nullable();
            $table->string('action', 20)->index(); // add, edit, convert, delete
            $table->unsignedBigInteger('ta_form_id')->nullable()->index();
            $table->string('form_no', 20)->nullable()->index();
            $table->string('form_type', 2)->nullable();
            $table->string('description');
            $table->json('changes')->nullable(); // [{field, old, new}]
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down()
    {
        Schema::dropIfExists('audit_logs');
    }
}
