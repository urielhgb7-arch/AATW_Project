<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Refuse to merge or rename existing identities automatically.
        if (DB::table('users')->selectRaw('lower(email) as normalized')->groupByRaw('lower(email)')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('E-mails utilisateurs en doublon sans distinction de casse : résolution manuelle requise.');
        }
        DB::statement('CREATE UNIQUE INDEX users_email_lower_us13_unique ON users (lower(email))');
        Schema::table('guardians', function (Blueprint $table) {
            $table->boolean('email_notifications')->default(true);
        });
        DB::statement('ALTER TABLE notification_logs DROP CONSTRAINT notification_logs_guardian_id_foreign');
        DB::statement('ALTER TABLE notification_logs ADD CONSTRAINT notification_logs_guardian_id_foreign FOREIGN KEY (guardian_id) REFERENCES guardians(id) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        throw new RuntimeException('Retour automatique refusé : préserver les préférences et journaux existants.');
    }
};
