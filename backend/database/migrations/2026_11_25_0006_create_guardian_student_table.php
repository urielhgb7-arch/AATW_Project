<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        });

        DB::statement('CREATE UNIQUE INDEX guardian_student_one_payer_unique ON guardian_student (student_id) WHERE is_payer = TRUE');
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_student');
    }
};
