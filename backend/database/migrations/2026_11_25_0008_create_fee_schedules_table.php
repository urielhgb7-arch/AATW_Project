<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
            $table->integer('amount');
            $table->timestamps();

            $table->unique(['fee_type_id', 'level', 'academic_year_id']);
        });

        DB::statement('ALTER TABLE fee_schedules ADD CONSTRAINT fee_schedules_amount_non_negative CHECK (amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_schedules');
    }
};
