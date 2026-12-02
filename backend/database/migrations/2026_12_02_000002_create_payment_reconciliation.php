<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            // Deliberately no FK to student_fees: this identity must survive
            // deletion of an unallocated target and must never turn into auto mode.
            $table->unsignedBigInteger('allocation_target_snapshot')->nullable();
            $table->boolean('allocation_intent_recorded')->default(false);
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_allocation_target_positive CHECK (allocation_target_snapshot IS NULL OR allocation_target_snapshot > 0)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_allocation_intent_consistent CHECK (allocation_intent_recorded OR allocation_target_snapshot IS NULL)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION us23_immutable_allocation_intent_v1() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.allocation_intent_recorded AND (
                    NEW.allocation_intent_recorded IS DISTINCT FROM OLD.allocation_intent_recorded OR
                    NEW.allocation_target_snapshot IS DISTINCT FROM OLD.allocation_target_snapshot
                ) THEN
                    RAISE EXCEPTION 'allocation intent is immutable' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER payments_immutable_allocation_intent
            BEFORE UPDATE OF allocation_intent_recorded, allocation_target_snapshot ON payments
            FOR EACH ROW EXECUTE FUNCTION us23_immutable_allocation_intent_v1();
        SQL);

        Schema::create('payment_reconciliation_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('reason');
            $table->string('previous_payment_status');
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'created_at']);
        });

        Schema::create('payment_reconciliation_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('payment_reconciliation_cases')->restrictOnDelete();
            $table->char('fingerprint', 64);
            $table->string('reason');
            $table->text('operator_reference');
            $table->text('operator_status');
            $table->text('provider_ref')->nullable();
            $table->bigInteger('reported_amount')->nullable();
            $table->text('reported_currency')->nullable();
            // PostgreSQL text cannot represent NUL or invalid UTF-8; keep the
            // original bytes even when the human-readable fields are unsafe.
            $table->json('raw_text_base64');
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->unique(['case_id', 'fingerprint'], 'payment_reconciliation_observation_unique');
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('LOCK TABLE payments, payment_reconciliation_cases, payment_reconciliation_observations IN ACCESS EXCLUSIVE MODE');
            if (DB::table('payment_reconciliation_cases')->exists()
                || DB::table('payments')->where('allocation_intent_recorded', true)->exists()) {
                throw new RuntimeException('Rollback US-23 refusé : des preuves ou des intentions de paiement existent.');
            }

            Schema::dropIfExists('payment_reconciliation_observations');
            Schema::dropIfExists('payment_reconciliation_cases');

            DB::unprepared(<<<'SQL'
                DROP TRIGGER payments_immutable_allocation_intent ON payments;
                DROP FUNCTION us23_immutable_allocation_intent_v1();
            SQL);
            DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_allocation_target_positive');
            DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_allocation_intent_consistent');

            Schema::table('payments', function (Blueprint $table): void {
                $table->dropColumn(['allocation_target_snapshot', 'allocation_intent_recorded']);
            });
        });
    }
};
