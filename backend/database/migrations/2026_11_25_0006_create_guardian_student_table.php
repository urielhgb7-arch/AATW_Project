<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardian_student', function (Blueprint $table) {
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('relationship')->nullable();
            $table->boolean('is_payer')->default(false);
            $table->timestamps();

            $table->primary(['guardian_id', 'student_id']);
            $table->index(['student_id', 'is_payer']);
            $table->unique(['student_id'], 'guardian_student_one_payer_unique')
                ->where('is_payer', true);

            // PostgreSQL gère l'index partiel : un seul payeur par élève est garanti en base.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_student');
    }
};
