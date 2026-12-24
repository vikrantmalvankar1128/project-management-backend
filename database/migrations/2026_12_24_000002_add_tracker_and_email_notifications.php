<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_notifications')->default(true)->after('password');
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('note')->nullable();
            $table->boolean('is_running')->default(false);
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('recipient');
            $table->string('subject');
            $table->string('type');
            $table->text('body');
            $table->string('status')->default('sent');
            $table->timestamps();
        });

        Schema::create('due_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('reminder_type');
            $table->date('reminded_on');
            $table->timestamps();
            $table->unique(['task_id', 'reminder_type', 'reminded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('due_reminder_logs');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('time_entries');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('email_notifications');
        });
    }
};
