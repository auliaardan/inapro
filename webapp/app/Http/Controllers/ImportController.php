<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use App\Support\Audit;
use App\Support\PatientExport;
use App\Support\PatientImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ImportController extends Controller
{
    public function show(Request $request)
    {
        return view('import', ['hospitals' => $request->user()->isAdmin() ? Hospital::orderBy('name')->pluck('name', 'id') : null, 'rows' => null]);
    }

    public function template()
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        $example = ['RM-0001', 'Contoh Pasien', '1955-03-21', '', '', '', 'Jawa', 'bpjs', 'no', 'obtained', '2025-02-01', 'alive', '', '',
            '2025-02-01', '14.2', '45', '2025-01-20', 'trus', '12', '5', 'acinar', '3', '4', 'T2a', 'N0', 'M0', '0', 'radical_prostatectomy', '2025-03-10'];
        $allowed = [['column', 'allowed values'], ['dates', '2025-03-21 or 21/03/2025'], ['nik', '16 digits, column formatted as Text']];
        foreach (['insurance' => 'insurance', 'family_history' => 'family_history', 'consent_status' => 'consent', 'vital_status' => 'vital_status', 'cause_of_death' => 'cause_of_death',
            'biopsy_method' => 'biopsy_method', 'histology' => 'histology', 'treatment_type' => 'treatment'] as $column => $key) {
            $allowed[] = [$column, implode(', ', array_keys(config("registry.$key")))];
        }
        foreach (['ct', 'cn', 'cm'] as $key) {
            $allowed[] = [$key, implode(', ', config("registry.$key"))];
        }
        PatientExport::xlsx($path, ['Patients' => [PatientImport::COLUMNS, $example], 'Allowed values' => $allowed]);

        return response()->download($path, 'inapro-import-template.xlsx')->deleteFileAfterSend();
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:5120'],
            'hospital_id' => $request->user()->isAdmin() ? ['required', 'exists:hospitals,id'] : ['prohibited'],
        ]);
        $hospitalId = $request->user()->isAdmin() ? $request->integer('hospital_id') : $request->user()->hospital_id;
        $file = $request->file('file');

        try {
            $raw = PatientImport::read($file->getRealPath(), strtolower($file->getClientOriginalExtension()));
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::warning('Import file unreadable', ['error' => $e::class]);

            return back()->withErrors(['file' => 'This file could not be read as a spreadsheet.']);
        }
        if (! $raw) {
            return back()->withErrors(['file' => 'The file has no patient rows.']);
        }

        // Held encrypted on the private disk, one pending import per user, until confirmed or replaced.
        Storage::disk('local')->put($this->pendingPath($request), Crypt::encryptString(json_encode(['hospital' => $hospitalId, 'rows' => $raw])));

        return view('import', [
            'hospitals' => null, 'rows' => PatientImport::check($raw, $hospitalId), 'hospital' => Hospital::findOrFail($hospitalId),
        ]);
    }

    public function confirm(Request $request)
    {
        $disk = Storage::disk('local');
        $path = $this->pendingPath($request);
        if (! $disk->exists($path)) {
            return redirect()->route('import')->withErrors(['file' => 'Upload the file again: the preview has expired.']);
        }
        $pending = json_decode(Crypt::decryptString($disk->get($path)), true);
        $disk->delete($path);
        if ($request->boolean('cancel')) {
            return redirect()->route('import')->with('status', 'Import cancelled. Nothing was saved.');
        }
        abort_unless($request->user()->isAdmin() || $pending['hospital'] === $request->user()->hospital_id, 403);

        // Checked again: someone may have added one of these patients since the preview.
        $rows = PatientImport::check($pending['rows'], $pending['hospital']);
        $saved = PatientImport::save($rows, $pending['hospital'], $request->user()->id);
        $skipped = count($rows) - $saved;
        Audit::log('imported', null, null, "Patients saved: $saved. Rows skipped: $skipped");

        return redirect()->route('patients.index')->with('status', $saved.' '.Str::plural('patient', $saved).' imported.'.($skipped ? " Rows with errors, not saved: $skipped." : ''));
    }

    private function pendingPath(Request $request): string
    {
        return "imports/{$request->user()->id}.bin";
    }
}
