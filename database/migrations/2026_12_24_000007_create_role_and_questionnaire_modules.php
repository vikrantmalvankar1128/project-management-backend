<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->string('department')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('questionnaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('assessment_role_id')->nullable()->constrained('assessment_roles')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();
        });

        Schema::create('questionnaire_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_id')->constrained()->onDelete('cascade');
            $table->text('prompt');
            $table->string('type', 30)->default('multiple_choice');
            $table->json('options')->nullable();
            $table->string('correct_option');
            $table->unsignedTinyInteger('points')->default(1);
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::table('assessments', function (Blueprint $table) {
            $table->foreignId('assessment_role_id')->nullable()->after('user_id')->constrained('assessment_roles')->nullOnDelete();
            $table->foreignId('questionnaire_id')->nullable()->after('assessment_role_id')->constrained('questionnaires')->nullOnDelete();
        });

        foreach (DB::table('assessments')->orderBy('id')->get() as $assessment) {
            $roleName = $assessment->role ?: 'General';
            $roleId = DB::table('assessment_roles')
                ->where('user_id', $assessment->user_id)
                ->where('name', $roleName)
                ->value('id');

            if (!$roleId) {
                $roleId = DB::table('assessment_roles')->insertGetId([
                    'user_id' => $assessment->user_id,
                    'name' => $roleName,
                    'department' => 'Engineering',
                    'description' => "Role used for {$roleName} screening.",
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $questionnaireId = DB::table('questionnaires')->insertGetId([
                'user_id' => $assessment->user_id,
                'assessment_role_id' => $roleId,
                'title' => $assessment->title . ' Questionnaire',
                'description' => $assessment->description,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach (DB::table('assessment_questions')->where('assessment_id', $assessment->id)->orderBy('sort_order')->get() as $question) {
                DB::table('questionnaire_questions')->insert([
                    'questionnaire_id' => $questionnaireId,
                    'prompt' => $question->prompt,
                    'type' => $question->type,
                    'options' => $question->options,
                    'correct_option' => $question->correct_option,
                    'points' => $question->points,
                    'sort_order' => $question->sort_order,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('assessments')->where('id', $assessment->id)->update([
                'assessment_role_id' => $roleId,
                'questionnaire_id' => $questionnaireId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('questionnaire_id');
            $table->dropConstrainedForeignId('assessment_role_id');
        });

        Schema::dropIfExists('questionnaire_questions');
        Schema::dropIfExists('questionnaires');
        Schema::dropIfExists('assessment_roles');
    }
};
