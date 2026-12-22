<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\FollowUp;
use App\Models\Hospital;
use App\Models\Treatment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HospitalController extends Controller
{
    public function index()
    {
        return view('admin.hospitals', ['hospitals' => Hospital::withCount(['patients', 'doctors'])->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $hospital = Hospital::create($request->validate($this->rules()));

        return redirect()->route('hospitals.edit', $hospital)->with('status', 'Hospital added. Now add its doctors.');
    }

    public function edit(Hospital $hospital)
    {
        return view('admin.hospital', ['hospital' => $hospital->load('doctors')]);
    }

    public function update(Request $request, Hospital $hospital)
    {
        $hospital->update($request->validate($this->rules($hospital)));

        return redirect()->route('hospitals.index')->with('status', 'Hospital updated.');
    }

    public function storeDoctor(Request $request, Hospital $hospital)
    {
        $hospital->doctors()->create($request->validateWithBag('doctor', [
            'name' => ['required', 'string', 'max:150', Rule::unique('doctors')->where('hospital_id', $hospital->id)],
            'specialty' => ['required', 'string', 'max:100'],
        ]));

        return back()->with('status', 'Doctor added.');
    }

    public function destroyDoctor(Doctor $doctor)
    {
        if (Treatment::where('doctor_id', $doctor->id)->exists() || FollowUp::where('doctor_id', $doctor->id)->exists()) {
            return back()->withErrors(['doctor' => "{$doctor->name} is named in patient records and cannot be deleted."]);
        }
        $doctor->delete();

        return back()->with('status', 'Doctor deleted.');
    }

    private function rules(?Hospital $hospital = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('hospitals')->ignore($hospital)],
            'code' => ['required', 'alpha_dash:ascii', 'max:12', Rule::unique('hospitals')->ignore($hospital)],
            'city' => ['required', 'string', 'max:80'],
        ];
    }
}
