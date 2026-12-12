<?php

namespace App\Services\Stats;

use App\Support\StudentSearch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class OpenFeesService
{
    public function report(array $filters): array
    {
        $page = $filters['page'];
        $perPage = $filters['per_page'];
        if ($page - 1 > intdiv(PHP_INT_MAX, $perPage)) {
            throw ValidationException::withMessages(['page' => 'Numéro de page trop élevé.']);
        }
        $offset = ($page - 1) * $perPage;
        $today = CarbonImmutable::now('Africa/Porto-Novo')->toDateString();
        $predicate = StudentSearch::predicate();

        // One statement keeps the page, totals and integrity checks on the same snapshot.
        $row = DB::selectOne(<<<SQL
            WITH search AS (SELECT ?::text AS q), params AS (
                SELECT ?::bigint AS year_id, ?::bigint AS class_id, ?::text AS status,
                       ?::date AS date_from, ?::date AS date_to, ?::date AS today
            ), scoped AS (
                SELECT f.id AS fee_id, f.enrollment_id, e.student_id,
                       concat_ws(' ', s.first_name, s.last_name) AS student_name,
                       c.id AS class_id, c.name AS class_name, t.id AS fee_type_id,
                       t.label AS fee_type, f.amount_due, f.amount_paid, f.due_date, f.status,
                       c.academic_year_id AS class_year, e.academic_year_id AS enrollment_year
                  FROM student_fees f
                  JOIN enrollments e ON e.id = f.enrollment_id
                  JOIN students s ON s.id = e.student_id
                  JOIN classes c ON c.id = e.class_id
                  JOIN fee_types t ON t.id = f.fee_type_id
                  CROSS JOIN params p CROSS JOIN search
                 WHERE e.academic_year_id = p.year_id
                   AND (p.class_id IS NULL OR e.class_id = p.class_id)
                   AND e.deleted_at IS NULL AND e.status <> 'cancelled'
                   AND (f.status IN ('pending', 'partial', 'overdue')
                        OR (f.status = 'paid' AND f.amount_paid <> f.amount_due)
                        OR f.status NOT IN ('pending', 'partial', 'overdue', 'paid', 'waived'))
                   AND NOT (f.status = 'pending' AND f.amount_due = 0 AND f.amount_paid = 0)
                   AND (p.status IS NULL OR f.status = p.status)
                   AND (p.date_from IS NULL OR f.due_date >= p.date_from)
                   AND (p.date_to IS NULL OR f.due_date <= p.date_to)
                   AND {$predicate}
            )
            SELECT
                (SELECT COUNT(*) FROM scoped f CROSS JOIN params p
                  WHERE f.status NOT IN ('pending', 'partial', 'overdue')
                     OR f.class_year <> f.enrollment_year OR f.amount_due <= 0
                     OR f.amount_paid < 0 OR f.amount_paid >= f.amount_due
                     OR (f.status = 'pending' AND f.amount_paid <> 0)
                     OR (f.status = 'partial' AND f.amount_paid <= 0)
                     OR (f.status = 'overdue' AND (f.due_date IS NULL OR f.due_date >= p.today)))
                + (SELECT COUNT(*) FROM scoped f WHERE f.amount_paid <>
                    (SELECT COALESCE(SUM(a.amount::bigint), 0) FROM payment_allocations a WHERE a.student_fee_id = f.fee_id))
                + (SELECT COUNT(*) FROM scoped f JOIN payment_allocations a ON a.student_fee_id = f.fee_id
                     JOIN payments pay ON pay.id = a.payment_id
                    WHERE pay.enrollment_id <> f.enrollment_id OR pay.status NOT IN ('succeeded', 'refunded')
                       OR pay.paid_at IS NULL OR pay.amount <= 0
                       OR pay.amount <> (SELECT COALESCE(SUM(a2.amount::bigint), 0) FROM payment_allocations a2 WHERE a2.payment_id = pay.id)
                       OR EXISTS (SELECT 1 FROM refunds r WHERE r.payment_id = pay.id AND r.status = 'processed')) AS anomalies,
                COALESCE((SELECT SUM(amount_due::bigint - amount_paid::bigint) FROM scoped), 0) AS total_remaining,
                (SELECT COUNT(*) FROM scoped) AS total_rows,
                COALESCE((SELECT json_agg(row_to_json(page_rows) ORDER BY page_rows.due_date NULLS LAST, page_rows.fee_id)
                  FROM (SELECT fee_id, enrollment_id, student_id, student_name, class_id, class_name,
                               fee_type_id, fee_type, due_date, status, amount_due, amount_paid,
                               amount_due::bigint - amount_paid::bigint AS amount_remaining
                          FROM scoped ORDER BY due_date NULLS LAST, fee_id LIMIT ? OFFSET ?) page_rows), '[]'::json) AS page_data
            SQL, [$filters['q'], $filters['academic_year_id'], $filters['class_id'], $filters['status'],
            $filters['from'], $filters['to'], $today, $perPage, $offset]);

        if ((int) $row->anomalies !== 0) {
            // The current schema cannot prove which fee a partial refund affected.
            throw new ServiceUnavailableHttpException(null, 'Frais incohérents ou remboursement non ventilable ; liste indisponible.');
        }
        $data = json_decode($row->page_data, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        foreach ($data as &$item) {
            foreach (['amount_due', 'amount_paid', 'amount_remaining'] as $key) {
                $item[$key] = $this->amount($item[$key]);
            }
        }
        unset($item);
        $count = (int) $row->total_rows;

        return [
            'total_remaining' => $this->amount($row->total_remaining),
            'data' => $data,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $count,
                'last_page' => max(1, intdiv($count, $perPage) + (int) ($count % $perPage !== 0)),
            ],
        ];
    }

    private function amount(int|string $value): int
    {
        $text = (string) $value;
        $max = PHP_INT_SIZE >= 8 ? '9007199254740991' : (string) PHP_INT_MAX;
        if (! ctype_digit($text) || strlen($text) > strlen($max)
            || (strlen($text) === strlen($max) && strcmp($text, $max) > 0)) {
            throw new ServiceUnavailableHttpException(null, 'Montant statistique hors plage ; liste indisponible.');
        }

        return (int) $text;
    }
}
