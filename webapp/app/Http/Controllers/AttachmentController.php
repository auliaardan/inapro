<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Files live outside the web root and are only served here, after the patient access check. */
class AttachmentController extends Controller
{
    public function store(Request $request, Patient $patient)
    {
        $data = $request->validateWithBag('file', [
            'category' => ['required', Rule::in(array_keys(config('registry.attachment')))],
            'happened_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ], ['file.max' => 'Files can be up to 10 MB.', 'file.uploaded' => 'The file did not upload. It may be larger than the server allows.'], ['happened_on' => 'date']);
        $file = $data['file'];

        $patient->attachments()->create([
            'category' => $data['category'], 'happened_on' => $data['happened_on'],
            'path' => $file->store("patients/{$patient->id}", 'local'),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getMimeType(), 'size' => $file->getSize(),
        ]);

        return redirect()->route('patients.show', $patient)->with('status', 'File added.');
    }

    public function show(Patient $patient, int $file)
    {
        $f = $patient->attachments()->findOrFail($file);
        abort_unless(Storage::disk('local')->exists($f->path), 404);
        Audit::log('opened file', 'Attachment #'.$f->id, $patient);

        return Storage::disk('local')->response($f->path, $f->original_name, [
            'Content-Type' => $f->mime,
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ], $f->mime === 'application/pdf' ? 'attachment' : 'inline');
    }

    public function destroy(Patient $patient, int $file)
    {
        $f = $patient->attachments()->findOrFail($file);
        $f->delete();
        Storage::disk('local')->delete($f->path);

        return redirect()->route('patients.show', $patient)->with('status', 'File deleted.');
    }
}
