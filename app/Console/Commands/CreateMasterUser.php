<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateMasterUser extends Command
{
    protected $signature = 'system:master:create {email} {--name=Usuario Master}';
    protected $description = 'Crea de forma segura una cuenta Master global con contraseña temporal.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('El correo no es válido.');
            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('Ya existe un usuario con ese correo.');
            return self::FAILURE;
        }

        $temporaryPassword = Str::password(20);
        $user = User::create([
            'name' => (string) $this->option('name'), 'email' => $email, 'password' => $temporaryPassword,
            'company_id' => null, 'station_id' => null, 'role' => 'master', 'role_id' => null,
            'active' => true, 'must_change_password' => true,
            'temporary_password_expires_at' => now()->addHours(config('security.passwords.temporary_lifetime_hours', 24)),
        ]);
        $user->forceFill(['is_master' => true])->save();

        $this->info('Cuenta Master creada.');
        $this->line("Correo: {$email}");
        $this->line("Contraseña temporal: {$temporaryPassword}");
        $this->warn('Copie esta contraseña ahora. No se puede recuperar y deberá cambiarse en el primer acceso.');
        return self::SUCCESS;
    }
}
