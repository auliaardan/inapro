<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function __invoke(Request $request)
    {
        $f = $request->validate(['user_id' => ['nullable', 'integer'], 'action' => ['nullable', 'string', 'max:40'], 'code' => ['nullable', 'string', 'max:20'], 'on' => ['nullable', 'date_format:Y-m-d']]);

        return view('admin.audit', [
            'logs' => AuditLog::with('patient:id,registry_code')
                ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
                ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
                ->when($f['on'] ?? null, fn ($q, $v) => $q->whereBetween('created_at', ["$v 00:00:00", "$v 23:59:59"]))
                ->when($f['code'] ?? null, fn ($q, $v) => $q->whereHas('patient', fn ($p) => $p->where('registry_code', trim($v))))
                ->latest('id')->paginate(50)->withQueryString(),
            'users' => User::orderBy('name')->pluck('name', 'id'),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action', 'action'),
        ]);
    }
}
