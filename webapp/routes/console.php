<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

Artisan::command('registry:admin {email} {name}', function (string $email, string $name) {
    if (User::where('email', $email)->exists()) {
        $this->error('That email already has an account.');

        return 1;
    }
    $password = Str::password(16, symbols: false);
    User::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => 'admin', 'must_change_password' => true]);
    $this->info("Admin created. Temporary password: $password");
})->purpose('Create the first admin account of a real installation');
