<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_types', function (Blueprint $table): void {
            $table->unique(['id', 'kind'], 'fee_types_id_kind_unique');
        });

        Schema::table('student_fees', function (Blueprint $table): void {
            $table->string('fee_kind_snapshot')->nullable();
        });

        DB::statement('UPDATE student_fees SET fee_kind_snapshot = fee_types.kind FROM fee_types WHERE student_fees.fee_type_id = fee_types.id');
        DB::statement('ALTER TABLE student_fees ALTER COLUMN fee_kind_snapshot SET NOT NULL');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION us23_student_fee_kind_snapshot_v1() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                SELECT kind INTO NEW.fee_kind_snapshot FROM fee_types WHERE id = NEW.fee_type_id;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER student_fees_set_fee_kind_snapshot
            BEFORE INSERT OR UPDATE OF fee_type_id ON student_fees
            FOR EACH ROW EXECUTE FUNCTION us23_student_fee_kind_snapshot_v1();
        SQL);

        Schema::table('student_fees', function (Blueprint $table): void {
            $table->index(['fee_type_id', 'fee_kind_snapshot'], 'student_fees_type_kind_index');
            $table->foreign(['fee_type_id', 'fee_kind_snapshot'], 'student_fees_type_kind_foreign')
                ->references(['id', 'kind'])->on('fee_types')
                ->restrictOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_fees', function (Blueprint $table): void {
            $table->dropForeign('student_fees_type_kind_foreign');
            $table->dropIndex('student_fees_type_kind_index');
        });

        DB::unprepared(<<<'SQL'
            DROP TRIGGER student_fees_set_fee_kind_snapshot ON student_fees;
            DROP FUNCTION us23_student_fee_kind_snapshot_v1();
        SQL);

        Schema::table('student_fees', function (Blueprint $table): void {
            $table->dropColumn('fee_kind_snapshot');
        });

        Schema::table('fee_types', function (Blueprint $table): void {
            $table->dropUnique('fee_types_id_kind_unique');
        });
    }
};
