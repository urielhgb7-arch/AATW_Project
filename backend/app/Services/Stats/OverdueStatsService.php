<?php

namespace App\Services\Stats;

use App\Support\StudentSearch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class OverdueStatsService
{
    /**
     * Return the report from one PostgreSQL statement: page, totals and anomaly
     * check consequently share the same MVCC snapshot even during a payment.
     *
     * @param  array{academic_year_id: int, class_id: ?int, page: int, per_page: int, from: ?string, to: ?string, granularity: string}  $filters
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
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
        $result = DB::selectOne(<<<SQL
            WITH scoped_fees AS (
                SELECT f.id AS fee_id, e.id AS enrollment_id, e.student_id, s.first_name, s.last_name,
                       c.name AS class_name, e.academic_year_id AS enrollment_year_id,
                       c.academic_year_id AS class_year_id, f.amount_due, f.amount_paid, f.due_date
                  FROM student_fees f
                  JOIN enrollments e ON e.id = f.enrollment_id
                  JOIN students s ON s.id = e.student_id
                  JOIN classes c ON c.id = e.class_id
                  CROSS JOIN (SELECT ?::text AS q) search
                 WHERE {$predicate}
                   AND e.academic_year_id = ?
                   AND (?::bigint IS NULL OR e.class_id = ?::bigint)
                   AND e.deleted_at IS NULL
                   AND e.status <> 'cancelled'
                   AND f.status = 'overdue'
            ), grouped AS (
                SELECT enrollment_id, student_id, first_name, last_name, class_name,
                       SUM(amount_due::bigint - amount_paid::bigint) AS amount_overdue,
                       MIN(due_date) AS oldest_due_date
                  FROM scoped_fees
                 WHERE (?::date IS NULL OR due_date >= ?::date)
                   AND (?::date IS NULL OR due_date <= ?::date)
                 GROUP BY enrollment_id, student_id, first_name, last_name, class_name
            )
            SELECT
                (SELECT COUNT(*) FROM scoped_fees
                  WHERE due_date IS NULL OR due_date >= ?::date OR amount_paid >= amount_due
                     OR enrollment_year_id <> class_year_id)
                + (SELECT COUNT(*) FROM scoped_fees f WHERE NOT EXISTS (
                     SELECT 1 FROM payment_allocations a JOIN refunds r ON r.payment_id = a.payment_id
                      WHERE a.student_fee_id = f.fee_id AND r.status = 'processed')
                   AND f.amount_paid <> (SELECT COALESCE(SUM(a.amount::bigint), 0)
                       FROM payment_allocations a WHERE a.student_fee_id = f.fee_id))
                + (SELECT COUNT(*) FROM scoped_fees f
                     JOIN payment_allocations a ON a.student_fee_id = f.fee_id
                     JOIN payments p ON p.id = a.payment_id
                    WHERE p.enrollment_id <> f.enrollment_id OR p.status NOT IN ('succeeded', 'refunded')
                       OR p.paid_at IS NULL OR p.amount <= 0
                       OR p.amount <> (SELECT COALESCE(SUM(a2.amount::bigint), 0) FROM payment_allocations a2 WHERE a2.payment_id = p.id)
                       OR EXISTS (SELECT 1 FROM refunds r WHERE r.payment_id = p.id AND r.status = 'processed' AND r.processed_at IS NULL)
                       OR (SELECT COALESCE(SUM(r.amount::bigint), 0) FROM refunds r WHERE r.payment_id = p.id AND r.status = 'processed') > p.amount
                       OR (p.status = 'refunded' AND (SELECT COALESCE(SUM(r.amount::bigint), 0) FROM refunds r WHERE r.payment_id = p.id AND r.status = 'processed') <> p.amount)
                       OR (p.status = 'succeeded' AND (SELECT COALESCE(SUM(r.amount::bigint), 0) FROM refunds r WHERE r.payment_id = p.id AND r.status = 'processed') = p.amount)) AS anomalies,
                COALESCE((SELECT SUM(amount_overdue) FROM grouped), 0) AS total_overdue,
                (SELECT COUNT(DISTINCT student_id) FROM grouped) AS students_count,
                (SELECT COUNT(*) FROM grouped) AS total_rows,
                COALESCE((SELECT json_agg(row_to_json(page_rows) ORDER BY page_rows.oldest_due_date, page_rows.enrollment_id)
                    FROM (
                        SELECT enrollment_id, concat_ws(' ', first_name, last_name) AS student_name,
                               class_name, amount_overdue, oldest_due_date,
                               (?::date - oldest_due_date) AS days_late
                          FROM grouped
                         ORDER BY oldest_due_date, enrollment_id
                         LIMIT ? OFFSET ?
                    ) page_rows), '[]'::json) AS page_data
            SQL, [$filters['q'] ?? null, $filters['academic_year_id'], $filters['class_id'], $filters['class_id'],
            $filters['from'], $filters['from'], $filters['to'], $filters['to'], $today, $today, $perPage, $offset]);

        if ((int) $result->anomalies !== 0) {
            // Do not quietly hide an inconsistent overdue line or disclose identities.
            throw new ServiceUnavailableHttpException(null, 'Des frais en retard sont incohérents ; le rapport ne peut pas être établi.');
        }

        $total = $this->integerAmount($result->total_overdue);
        $rows = json_decode($result->page_data, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        foreach ($rows as &$row) {
            $row['amount_overdue'] = $this->integerAmount($row['amount_overdue']);
        }
        unset($row);
        $count = (int) $result->total_rows;

        return [
            'total_overdue' => $total,
            'students_count' => (int) $result->students_count,
            'data' => $rows,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $count,
                'last_page' => max(1, intdiv($count, $perPage) + (int) ($count % $perPage !== 0)),
            ],
        ];
    }

    private function integerAmount(int|string $amount): int
    {
        $raw = (string) $amount;
        $max = PHP_INT_SIZE >= 8 ? '9007199254740991' : (string) PHP_INT_MAX; // Exact in PHP and the JavaScript dashboard.
        if (! ctype_digit($raw) || strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)) {
            throw new ServiceUnavailableHttpException(null, 'Montant statistique hors plage ; rapport indisponible.');
        }

        return (int) $raw;
    }
}
