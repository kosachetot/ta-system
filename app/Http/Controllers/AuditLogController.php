<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    // Newest first. Filters: ?action=add|edit|convert|delete, ?q= (form no., user, description), ?from= / ?to= (dates)
    public function index(Request $request)
    {
        $logs = AuditLog::query()
            ->when(in_array($request->action, ['add', 'edit', 'convert', 'delete'], true), fn ($q) => $q->where('action', $request->action))
            ->when($request->q, function ($query, $term) {
                $query->where(function ($sub) use ($term) {
                    $sub->where('form_no', 'like', "%{$term}%")
                        ->orWhere('user_name', 'like', "%{$term}%")
                        ->orWhere('username', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%");
                });
            })
            ->when($request->from, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($request->to, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($logs);
    }
}
