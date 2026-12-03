<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->foreignId('student_fee_id')
                ->nullable()
                ->after('guardian_id')
                ->constrained('student_fees')
                ->nullOnDelete();
            $table->date('sent_date')->nullable()->after('sent_at');

            $table->unique(
                ['student_fee_id', 'template_key', 'channel', 'sent_date'],
                'notification_logs_fee_template_day_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropUnique('notification_logs_fee_template_day_unique');
            $table->dropConstrainedForeignId('student_fee_id');
            $table->dropColumn('sent_date');
        });
    }
};
