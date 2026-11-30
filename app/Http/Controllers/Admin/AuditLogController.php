<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewReports', currentHotel());

        $logs = AuditLog::query()
            ->with('user')
            ->when($request->string('action')->toString(), fn ($q, $action) => $q->where('action', 'like', '%'.$action.'%'))
            ->latest('created_at')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'user' => $log->user?->name,
                'ip' => $log->ip,
                'meta' => $log->meta,
                'createdAt' => $log->created_at?->toDayDateTimeString(),
            ]);

        return Inertia::render('admin/audit-logs/index', [
            'logs' => $logs,
            'filters' => ['action' => $request->string('action')->toString()],
        ]);
    }
}
