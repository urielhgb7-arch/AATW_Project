<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_counters', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedBigInteger('last_number');
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('receipt_number')->nullable()->unique();
            $table->json('receipt_snapshot')->nullable();
            $table->string('cash_note', 255)->nullable();
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_receipt_pair_check CHECK ((receipt_number IS NULL) = (receipt_snapshot IS NULL))');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION us25_immutable_receipt_v1() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.receipt_number IS NOT NULL AND (
                    NEW.receipt_number IS DISTINCT FROM OLD.receipt_number OR
                    NEW.receipt_snapshot::jsonb IS DISTINCT FROM OLD.receipt_snapshot::jsonb
                ) THEN
                    RAISE EXCEPTION 'receipt is immutable' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER payments_receipt_immutable BEFORE UPDATE ON payments
            FOR EACH ROW EXECUTE FUNCTION us25_immutable_receipt_v1();
        SQL);
    }

    public function down(): void
    {
        if (DB::table('payments')->whereNotNull('receipt_number')->exists()) {
            throw new RuntimeException('Des reçus existent : leur suppression automatique est interdite.');
        }
        DB::unprepared('DROP TRIGGER payments_receipt_immutable ON payments; DROP FUNCTION us25_immutable_receipt_v1();');
        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_receipt_pair_check');
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique(['receipt_number']);
            $table->dropColumn(['receipt_number', 'receipt_snapshot', 'cash_note']);
        });
        Schema::dropIfExists('receipt_counters');
    }
};
