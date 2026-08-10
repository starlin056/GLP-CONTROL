<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('invoice_templates')->where('paper_size', 'LASER')->update(['paper_size' => 'LASER_80MM']);
    }

    public function down(): void
    {
        DB::table('invoice_templates')->where('paper_size', 'LASER_80MM')->update(['paper_size' => 'LASER']);
    }
};
