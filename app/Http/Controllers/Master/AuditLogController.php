<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with(['company', 'user', 'station'])
            ->when($request->filled('company_id'), fn ($query) => $query->where('company_id', $request->integer('company_id')))
            ->when($request->filled('module'), fn ($query) => $query->where('module', $request->string('module')))
            ->when($request->filled('action'), fn ($query) => $query->where('action', $request->string('action')))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(function ($inner) use ($term) {
                    $inner->where('action', 'like', $term)
                        ->orWhere('module', 'like', $term)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $term));
                });
            })
            ->latest('created_at')
            ->paginate(30)
            ->withQueryString();

        return view('master.audit.index', [
            'logs' => $logs,
            'companies' => Company::orderBy('legal_name')->get(),
            'modules' => AuditLog::distinct()->orderBy('module')->pluck('module'),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
