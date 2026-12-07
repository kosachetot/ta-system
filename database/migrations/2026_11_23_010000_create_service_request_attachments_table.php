<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServiceRequestAttachmentsTable extends Migration
{
    public function up()
    {
        // Photos an employee adds to a request (e.g. the error on screen), for ICT's reference.
        // Files live in storage/app/request-attachments (not public); they are sent only to the owner and ICT.
        Schema::create('service_request_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_request_id')->index();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 50);
            $table->unsignedInteger('size'); // bytes
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('service_request_attachments');
    }
}
