<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::table('fiscal_authorizations', fn (Blueprint $table) => $table->date('registered_at')->nullable()->after('valid_until')); } public function down(): void { Schema::table('fiscal_authorizations', fn (Blueprint $table) => $table->dropColumn('registered_at')); } };
