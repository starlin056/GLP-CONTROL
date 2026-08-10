<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with(['user', 'station'])->where('company_id', $request->user()->company_id)->when($request->filled('module'), fn ($q) => $q->where('module', $request->module))->when($request->filled('action'), fn ($q) => $q->where('action', $request->action))->latest('created_at')->paginate(20)->withQueryString();
        return view('audit.index', ['logs' => $logs, 'modules' => AuditLog::where('company_id', $request->user()->company_id)->distinct()->orderBy('module')->pluck('module'), 'actions' => AuditLog::where('company_id', $request->user()->company_id)->distinct()->orderBy('action')->pluck('action')]);
    }
}
