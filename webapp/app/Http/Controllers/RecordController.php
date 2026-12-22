<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** PSA results, treatments, imaging and follow-up visits: same screens, different fields. */
class RecordController extends Controller
{
    public const TYPES = [
        'psa' => ['relation' => 'psaResults', 'title' => 'PSA result'],
        'treatment' => ['relation' => 'treatments', 'title' => 'Treatment'],
        'imaging' => ['relation' => 'imagings', 'title' => 'Imaging'],
        'follow-up' => ['relation' => 'followUps', 'title' => 'Follow-up visit'],
    ];

    public function create(Patient $patient, string $type)
    {
        return $this->form($patient, $type, $patient->{self::TYPES[$type]['relation']}()->make());
    }

    public function edit(Patient $patient, string $type, int $id)
    {
        return $this->form($patient, $type, $this->find($patient, $type, $id));
    }

    public function store(Request $request, Patient $patient, string $type)
    {
        $patient->{self::TYPES[$type]['relation']}()->create($request->validate($this->rules($patient, $type), [], $this->names()));

        return $this->back($patient, self::TYPES[$type]['title'].' added.');
    }

    public function update(Request $request, Patient $patient, string $type, int $id)
    {
        $this->find($patient, $type, $id)->update($request->validate($this->rules($patient, $type), [], $this->names()));

        return $this->back($patient, self::TYPES[$type]['title'].' updated.');
    }

    public function destroy(Patient $patient, string $type, int $id)
    {
        $this->find($patient, $type, $id)->delete();

        return $this->back($patient, self::TYPES[$type]['title'].' deleted.');
    }

    private function find(Patient $patient, string $type, int $id)
    {
        return $patient->{self::TYPES[$type]['relation']}()->findOrFail($id);
    }

    private function back(Patient $patient, string $message)
    {
        return redirect()->route('patients.show', $patient)->with('status', $message);
    }

    private function form(Patient $patient, string $type, $record)
    {
        return view('patients.record', [
            'patient' => $patient, 'type' => $type, 'title' => self::TYPES[$type]['title'], 'record' => $record,
            'doctors' => $patient->hospital->doctors->pluck('name', 'id'),
        ]);
    }

    private function names(): array
    {
        return ['happened_on' => 'date', 'ended_on' => 'end date', 'value' => 'PSA', 'ipss' => 'IPSS', 'iief5' => 'IIEF-5', 'doctor_id' => 'doctor'];
    }

    private function rules(Patient $patient, string $type): array
    {
        $in = fn (string $key) => Rule::in(array_keys(config("registry.$key")));
        $text = ['nullable', 'string', 'max:5000'];
        $latest = $patient->died_on?->toDateString() ?? 'today';
        $date = ['date_format:Y-m-d', 'after_or_equal:'.$patient->date_of_birth->toDateString(), 'before_or_equal:'.$latest];
        $doctor = ['nullable', Rule::exists('doctors', 'id')->where('hospital_id', $patient->hospital_id)];

        return ['happened_on' => ['required', ...$date]] + match ($type) {
            'psa' => ['value' => ['required', 'numeric', 'min:0', 'max:99999', 'decimal:0,3'], 'testosterone' => ['nullable', 'numeric', 'min:0', 'max:5000', 'decimal:0,2']],
            'treatment' => ['type' => ['required', $in('treatment')], 'ended_on' => ['nullable', ...$date, 'after_or_equal:happened_on'], 'doctor_id' => $doctor,
                'margin' => ['nullable', $in('margin'), 'prohibited_unless:type,radical_prostatectomy'], 'details' => $text, 'complications' => $text],
            'imaging' => ['modality' => ['required', $in('modality')], 'result' => ['nullable', $in('imaging_result')], 'findings' => $text],
            'follow-up' => ['doctor_id' => $doctor, 'disease_status' => ['nullable', $in('disease_status')], 'ipss' => ['nullable', 'integer', 'between:0,35'],
                'iief5' => ['nullable', 'integer', 'between:1,25'], 'pads_per_day' => ['nullable', 'integer', 'between:0,20'],
                'subjective' => $text, 'objective' => $text, 'assessment' => $text, 'plan' => $text],
        };
    }
}
