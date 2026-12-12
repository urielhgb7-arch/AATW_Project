<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * US-27 : le journal d'audit est en ajout seul, y compris en SQL direct.
 *
 * Un déclencheur refuse toute modification et toute suppression d'une ligne,
 * sauf la mise à null de `user_id` faite par la clé étrangère quand un
 * utilisateur est supprimé (ON DELETE SET NULL) : la trace reste, l'auteur
 * devient anonyme.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE'
                    AND OLD.user_id IS NOT NULL
                    AND NEW.user_id IS NULL
                    AND (NEW.id, NEW.action, NEW.subject_type, NEW.subject_id, NEW.old_values, NEW.new_values, NEW.created_at, NEW.updated_at)
                        IS NOT DISTINCT FROM
                        (OLD.id, OLD.action, OLD.subject_type, OLD.subject_id, OLD.old_values, OLD.new_values, OLD.created_at, OLD.updated_at)
                THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'audit_logs est en ajout seul (% refusé)', TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER audit_logs_append_only
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION audit_logs_append_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS audit_logs_append_only ON audit_logs;
            DROP FUNCTION IF EXISTS audit_logs_append_only();
            SQL);
    }
};
