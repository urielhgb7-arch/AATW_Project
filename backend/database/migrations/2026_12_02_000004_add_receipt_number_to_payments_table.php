<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedSmallInteger('receipt_year')->nullable();
            $table->string('receipt_number', 32)->nullable();
            $table->unique(['receipt_year', 'receipt_number']);
            $table->index('receipt_number');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique(['receipt_year', 'receipt_number']);
            $table->dropIndex(['receipt_number']);
            $table->dropColumn(['receipt_year', 'receipt_number']);
        });
    }
};
