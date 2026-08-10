<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('station_id')->constrained()->cascadeOnDelete();
            $table->string('maintainable_type', 100)->nullable();
            $table->unsignedBigInteger('maintainable_id')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('maintenance_type', 30)->default('preventive');
            $table->string('priority', 20)->default('medium');
            $table->string('status', 20)->default('scheduled');
            $table->dateTime('scheduled_for')->nullable();
            $table->date('due_date');
            $table->unsignedInteger('repeat_interval_days')->nullable();
            $table->string('vendor', 180)->nullable();
            $table->decimal('estimated_cost', 14, 2)->nullable();
            $table->decimal('actual_cost', 14, 2)->nullable();
            $table->text('completion_notes')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->date('next_due_date')->nullable();
            $table->string('attachment_path')->nullable();
            $table->timestamps();

            $table->index(['station_id', 'status', 'due_date']);
            $table->index(['maintainable_type', 'maintainable_id']);
        });

        Schema::create('maintenance_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_task_id')->constrained('maintenance_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reminder_type', 20);
            $table->date('reminder_date');
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['maintenance_task_id', 'user_id', 'reminder_type', 'reminder_date'], 'maintenance_reminder_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_reminders');
        Schema::dropIfExists('maintenance_tasks');
    }
};
