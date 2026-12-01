<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE enrollments IN ACCESS EXCLUSIVE MODE');

            Schema::table('enrollments', function (Blueprint $table): void {
                $table->dropUnique(['student_id', 'academic_year_id']);
            });

            DB::statement('CREATE UNIQUE INDEX enrollments_student_year_active_unique ON enrollments (student_id, academic_year_id) WHERE deleted_at IS NULL');
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            // Hold the lock through the duplicate check and constraint creation:
            // a concurrent enrollment must not invalidate the check.
            DB::statement('LOCK TABLE enrollments IN ACCESS EXCLUSIVE MODE');

            $duplicatePairs = (int) DB::scalar('SELECT COUNT(*) FROM (SELECT 1 FROM enrollments GROUP BY student_id, academic_year_id HAVING COUNT(*) > 1) AS duplicate_pairs');
            if ($duplicatePairs > 0) {
                throw new RuntimeException('Cannot restore the original enrollment uniqueness: multiple historical enrollments exist for the same student and year. Resolve them under an approved data-retention procedure; no rows were removed.');
            }

            DB::statement('DROP INDEX enrollments_student_year_active_unique');

            Schema::table('enrollments', function (Blueprint $table): void {
                $table->unique(['student_id', 'academic_year_id']);
            });
        });
    }
};
