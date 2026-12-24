<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('title');
            $table->string('role');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            $table->unsignedTinyInteger('pass_score')->default(70);
            $table->string('status', 20)->default('draft');
            $table->string('public_token', 64)->unique();
            $table->timestamps();
        });

        Schema::create('assessment_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->onDelete('cascade');
            $table->text('prompt');
            $table->string('type', 30)->default('multiple_choice');
            $table->json('options')->nullable();
            $table->string('correct_option');
            $table->unsignedTinyInteger('points')->default(1);
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::create('assessment_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('invite_token', 64)->unique();
            $table->string('status', 20)->default('invited');
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('max_score')->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->string('recommendation', 30)->default('pending');
            $table->text('recruiter_notes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['assessment_id', 'email']);
        });

        Schema::create('assessment_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_candidate_id')->constrained('assessment_candidates')->onDelete('cascade');
            $table->foreignId('assessment_question_id')->constrained('assessment_questions')->onDelete('cascade');
            $table->text('answer')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->unsignedTinyInteger('awarded_points')->default(0);
            $table->timestamps();

            $table->unique(['assessment_candidate_id', 'assessment_question_id'], 'assessment_answer_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_answers');
        Schema::dropIfExists('assessment_candidates');
        Schema::dropIfExists('assessment_questions');
        Schema::dropIfExists('assessments');
    }
};
