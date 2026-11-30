<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installment_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('level');
            $table->integer('rank');
            $table->date('due_date');
            $table->timestamps();

            $table->unique(['academic_year_id', 'level', 'rank']);
        });

        // A fixed numeric scale would round extra decimal places before a CHECK can reject them.
        DB::statement('ALTER TABLE installment_plans ADD COLUMN percentage NUMERIC NOT NULL');
        DB::statement('ALTER TABLE installment_plans ADD CONSTRAINT installment_plans_rank_positive CHECK (rank >= 1)');
        DB::statement('ALTER TABLE installment_plans ADD CONSTRAINT installment_plans_percentage_range CHECK (percentage > 0 AND percentage <= 100)');
        DB::statement('ALTER TABLE installment_plans ADD CONSTRAINT installment_plans_percentage_precision CHECK (scale(percentage) <= 2)');
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_plans');
    }
};
