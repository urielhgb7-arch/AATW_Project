<?php

namespace App\Support;

/** Fixed SQL predicate; the user search is passed separately as the search.q binding. */
final class StudentSearch
{
    public static function predicate(): string
    {
        return <<<'SQL'
            (search.q IS NULL
             OR strpos(lower(concat_ws(' ', s.first_name, s.last_name)), lower(search.q)) > 0
             OR strpos(lower(concat_ws(' ', s.last_name, s.first_name)), lower(search.q)) > 0
             OR strpos(lower(s.matricule), lower(search.q)) > 0
             OR EXISTS (SELECT 1 FROM guardian_student gs JOIN guardians g ON g.id = gs.guardian_id
                         WHERE gs.student_id = s.id AND strpos(lower(g.full_name), lower(search.q)) > 0))
            SQL;
    }
}
