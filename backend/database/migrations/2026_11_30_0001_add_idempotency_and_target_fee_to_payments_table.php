<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('idempotency_key')->nullable()->after('uuid');
            $table->string('request_hash', 64)->nullable()->after('idempotency_key');
            $table->foreignId('target_student_fee_id')
                ->nullable()
                ->after('enrollment_id')
                ->constrained('student_fees')
                ->nullOnDelete();

            $table->unique(['received_by', 'idempotency_key'], 'payments_actor_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_actor_idempotency_unique');
            $table->dropConstrainedForeignId('target_student_fee_id');
            $table->dropColumn(['idempotency_key', 'request_hash']);
        });
    }
};
