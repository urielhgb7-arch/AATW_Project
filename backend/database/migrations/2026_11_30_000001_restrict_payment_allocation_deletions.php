<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_allocations', function (Blueprint $table): void {
            $table->dropForeign(['payment_id']);
            $table->dropForeign(['student_fee_id']);

            $table->foreign('payment_id')->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('student_fee_id')->references('id')->on('student_fees')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_allocations', function (Blueprint $table): void {
            $table->dropForeign(['payment_id']);
            $table->dropForeign(['student_fee_id']);

            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
            $table->foreign('student_fee_id')->references('id')->on('student_fees')->cascadeOnDelete();
        });
    }
};
