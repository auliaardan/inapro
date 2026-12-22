<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use App\Support\RegistryStats;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $filters = $request->validate([
            'hospital_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'integer', 'between:1990,2100'],
            'to' => ['nullable', 'integer', 'between:1990,2100'],
        ]);
        $user = $request->user();

        return view('dashboard', [
            's' => (new RegistryStats($user, $filters))->all(),
            'hospitals' => $user->role === 'clinician' ? collect() : Hospital::orderBy('name')->get(),
            'user' => $user,
        ]);
    }
}
