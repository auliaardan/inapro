<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use App\Support\Audit;
use App\Support\PatientExport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExportController extends Controller
{
    public function show(Request $request)
    {
        return view('export', [
            'user' => $request->user(),
            'hospitals' => $request->user()->role === 'clinician' ? null : Hospital::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function download(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'kind' => ['required', Rule::in($user->seesIdentity() ? ['deidentified', 'identified'] : ['deidentified'])],
            'purpose' => ['required', 'string', 'min:10', 'max:300'],
            'hospital_id' => ['nullable', 'integer'],
            'risk' => ['nullable', Rule::in(array_keys(config('registry.risk')))],
            'from' => ['nullable', 'integer', 'between:1990,2100'],
            'to' => ['nullable', 'integer', 'between:1990,2100'],
        ], ['purpose.min' => 'Say in a few words what the data is for.']);
        $identified = $data['kind'] === 'identified';

        $path = tempnam(sys_get_temp_dir(), 'exp');
        $count = PatientExport::write(PatientExport::query($user, $identified, $data), $path, $identified);
        Audit::log('exported', null, null, "{$data['kind']}, patients: $count. Purpose: {$data['purpose']}");

        return response()->download($path, 'inapro-'.$data['kind'].'-'.today()->toDateString().'.xlsx')->deleteFileAfterSend();
    }
}
