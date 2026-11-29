<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained()->restrictOnDelete();
            $table->integer('installment_rank')->nullable();
            $table->integer('amount_due');
            $table->integer('amount_paid')->default(0);
            $table->date('due_date')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();

            $table->index(['enrollment_id', 'status', 'due_date']);
            $table->index('status');
        });

        DB::statement('ALTER TABLE student_fees ADD CONSTRAINT student_fees_rank_positive CHECK (installment_rank >= 1)');
        DB::statement('ALTER TABLE student_fees ADD CONSTRAINT student_fees_due_non_negative CHECK (amount_due >= 0)');
        DB::statement('ALTER TABLE student_fees ADD CONSTRAINT student_fees_paid_non_negative CHECK (amount_paid >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('student_fees');
    }
};
