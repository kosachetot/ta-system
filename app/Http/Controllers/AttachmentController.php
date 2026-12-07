<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequestAttachment;
use App\Services\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    // Sends a photo only to the employee who filed the request, or to ICT staff
    public function show(Request $request, ServiceRequestAttachment $attachment, UserRole $roles)
    {
        $owner = (int) optional($attachment->serviceRequest)->user_id === (int) $request->user()->id;

        if (! $owner && ! $roles->isIct($request->user())) {
            abort(404);
        }

        if (! Storage::exists($attachment->path)) {
            abort(404);
        }

        return Storage::response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
