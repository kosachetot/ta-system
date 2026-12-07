<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceRequestAttachment extends Model
{
    protected $fillable = ['service_request_id', 'path', 'original_name', 'mime', 'size'];

    protected $hidden = ['path']; // the app downloads files through /attachments/{id}, never by path

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class);
    }
}
