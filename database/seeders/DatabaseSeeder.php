<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Seguro para producción: solo instala catálogos de control de acceso.
        // Empresas y cuentas se crean mediante flujos auditados o comandos.
        $this->call(AccessControlSeeder::class);
    }
}
