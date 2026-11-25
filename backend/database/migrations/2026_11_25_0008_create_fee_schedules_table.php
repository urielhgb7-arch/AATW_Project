<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_type_id')->constrained()->cascadeOnDelete();
            $table->string('level');
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->integer('amount')->check('amount >= 0', 'fee_schedules_amount_non_negative');
            $table->timestamps();

            $table->unique(['fee_type_id', 'level', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_schedules');
    }
};
