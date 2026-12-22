<?php

namespace App\Http\Controllers;

use App\Models\Diagnosis;
use App\Models\Hospital;
use App\Models\Patient;
use App\Support\Audit;
use App\Support\PatientRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'risk' => ['nullable', 'string', 'max:20'],
            'hospital_id' => ['nullable', 'integer'],
            'show' => ['nullable', 'in:overdue,incomplete,deleted'],
        ]);
        $q = trim($f['q'] ?? '');
        $show = $f['show'] ?? null;
        $cutoff = today()->subMonths(config('registry.follow_up_months'))->toDateString();

        $patients = Patient::visibleTo($user)
            ->with(['hospital', 'diagnosis'])->withLastContact()
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($q, $user) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
                $w->where('registry_code', $q);
                if ($user->seesIdentity()) {
                    $w->orWhereRaw("name like ? escape '!'", [$like]);
                    $w->orWhere('medical_record_number', $q);
                }
            }))
            ->when(($f['risk'] ?? null) === 'none', fn ($query) => $query->whereDoesntHave('diagnosis', fn ($d) => $d->whereNotNull('risk_group')))
            ->when(($f['risk'] ?? 'none') !== 'none', fn ($query) => $query->whereRelation('diagnosis', 'risk_group', $f['risk']))
            ->when($f['hospital_id'] ?? null, fn ($query, $id) => $query->where('hospital_id', $id))
            ->when($show === 'deleted' && $user->isAdmin(), fn ($query) => $query->onlyTrashed())
            ->when($show === 'overdue', function ($query) use ($cutoff) {
                $query->where('vital_status', 'alive')->whereRelation('diagnosis', 'diagnosed_on', '<', $cutoff);
                foreach (['psaResults', 'treatments', 'followUps', 'imagings'] as $relation) {
                    $query->whereDoesntHave($relation, fn ($r) => $r->where('happened_on', '>=', $cutoff));
                }
            })
            ->when($show === 'incomplete', fn ($query) => $query->where(fn ($w) => $w
                ->where('consent_status', 'pending')
                ->orWhereDoesntHave('treatments')
                ->orWhereDoesntHave('diagnosis', fn ($d) => $d->whereNotNull(['diagnosed_on', 'psa', 'isup', 'ct', 'cn', 'cm'])->where('ct', '!=', 'TX'))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('patients.index', [
            'patients' => $patients, 'user' => $user, 'show' => $show,
            'hospitals' => $user->role === 'clinician' ? collect() : Hospital::orderBy('name')->get(),
        ]);
    }

    public function show(Request $request, Patient $patient)
    {
        $user = $request->user();
        $patient = Patient::withLastContact()->with(['hospital', 'diagnosis', 'psaResults', 'treatments.doctor', 'imagings', 'followUps.doctor', 'attachments'])->findOrFail($patient->id);
        Audit::log('viewed', 'Patient #'.$patient->id, $patient);

        return view('patients.show', ['patient' => $patient, 'user' => $user, 'd' => $patient->diagnosis ?? new Diagnosis]);
    }

    public function create(Request $request)
    {
        return $this->form($request, new Patient(['vital_status' => 'alive', 'consent_status' => 'pending']));
    }

    public function edit(Request $request, Patient $patient)
    {
        Audit::log('viewed', 'Patient #'.$patient->id, $patient, 'Opened for editing');

        return $this->form($request, $patient);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $hospitalId = $user->isAdmin()
            ? (int) $request->validate(['hospital_id' => ['required', 'exists:hospitals,id']])['hospital_id']
            : $user->hospital_id;
        $data = $request->validate(PatientRules::rules($hospitalId), [], PatientRules::names());

        $patient = DB::transaction(function () use ($data, $hospitalId, $user) {
            $patient = new Patient($data);
            $patient->hospital_id = $hospitalId;
            $patient->created_by = $user->id;
            $patient->save();
            $patient->diagnosis()->create($data);

            return $patient;
        });

        return redirect()->route('patients.show', $patient)->with('status', "Patient added as {$patient->registry_code}. Next, add PSA results and treatment.");
    }

    public function update(Request $request, Patient $patient)
    {
        $data = $request->validate(PatientRules::rules($patient->hospital_id, $patient), [], PatientRules::names());

        DB::transaction(function () use ($patient, $data) {
            $patient->update($data);
            ($patient->diagnosis ?? $patient->diagnosis()->make())->fill($data)->save();
        });

        return redirect()->route('patients.show', $patient)->with('status', 'Changes saved.');
    }

    public function destroy(Patient $patient)
    {
        $patient->delete();

        return redirect()->route('patients.index')->with('status', "{$patient->registry_code} deleted. You can restore it from the Deleted filter.");
    }

    public function restore(string $code)
    {
        $patient = Patient::onlyTrashed()->where('registry_code', $code)->firstOrFail();
        $patient->restore();
        Audit::log('restored', 'Patient #'.$patient->id, $patient);

        return redirect()->route('patients.show', $patient)->with('status', 'Patient restored.');
    }

    private function form(Request $request, Patient $patient)
    {
        return view('patients.form', [
            'patient' => $patient,
            'd' => $patient->diagnosis ?? new Diagnosis,
            'hospitals' => $request->user()->isAdmin() ? Hospital::orderBy('name')->pluck('name', 'id') : null,
        ]);
    }
}
