<?php

namespace App\Services\Stats;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class StatsService
{
    /**
     * Balance reports filter fees by their due date, not by payment date.
     * All balance aggregates and consistency checks are read in one SQL statement.
     */
    public function balances(array $filters): array
    {
        $today = CarbonImmutable::now('Africa/Porto-Novo')->toDateString();
        $row = DB::selectOne(<<<'SQL'
            WITH params AS (
                SELECT ?::bigint AS year_id, ?::bigint AS class_id,
                       ?::date AS date_from, ?::date AS date_to, ?::date AS today
            ), enrolled AS (
                SELECT e.id, e.student_id, e.class_id, c.name AS class_name,
                       c.academic_year_id AS class_year, e.academic_year_id AS enrollment_year
                  FROM enrollments e JOIN classes c ON c.id = e.class_id CROSS JOIN params p
                 WHERE e.academic_year_id = p.year_id AND (p.class_id IS NULL OR e.class_id = p.class_id)
                   AND e.deleted_at IS NULL AND e.status <> 'cancelled'
            ), fees AS (
                SELECT f.id, f.enrollment_id, f.amount_due, f.amount_paid, f.status, f.due_date,
                       e.student_id, e.class_id, e.class_name, t.kind
                  FROM student_fees f JOIN enrolled e ON e.id = f.enrollment_id
                  JOIN fee_types t ON t.id = f.fee_type_id CROSS JOIN params p
                 WHERE f.status <> 'waived'
                   AND (p.date_from IS NULL OR f.due_date >= p.date_from)
                   AND (p.date_to IS NULL OR f.due_date <= p.date_to)
            ), selected_allocations AS (
                SELECT a.payment_id, a.student_fee_id, a.amount, f.enrollment_id,
                       pay.enrollment_id AS payment_enrollment, pay.status AS payment_status,
                       pay.paid_at, pay.amount AS payment_amount, pay.method
                  FROM payment_allocations a JOIN fees f ON f.id = a.student_fee_id
                  JOIN payments pay ON pay.id = a.payment_id
            ), selected_payments AS (
                SELECT payment_id, payment_status, payment_amount, method,
                       SUM(amount::bigint) AS selected_amount
                  FROM selected_allocations GROUP BY payment_id, payment_status, payment_amount, method
            ), payment_details AS (
                SELECT sp.*,
                       (SELECT COALESCE(SUM(a.amount::bigint), 0) FROM payment_allocations a WHERE a.payment_id = sp.payment_id) AS all_amount,
                       (SELECT COALESCE(SUM(r.amount::bigint), 0) FROM refunds r WHERE r.payment_id = sp.payment_id AND r.status = 'processed') AS refunds,
                       (SELECT COUNT(*) FROM refunds r WHERE r.payment_id = sp.payment_id AND r.status = 'processed' AND r.processed_at IS NULL) AS missing_refund_date
                  FROM selected_payments sp
            ), method_sums AS (
                SELECT method, SUM(selected_amount - refunds) AS amount FROM payment_details GROUP BY method
            ), kind_sums AS (
                SELECT kind, SUM(amount_paid::bigint) AS amount FROM fees GROUP BY kind
            ), class_sums AS (
                SELECT c.id AS class_id, c.name AS class_name,
                       COALESCE(SUM(f.amount_due::bigint), 0) AS amount_due,
                       COALESCE(SUM(f.amount_paid::bigint), 0) AS amount_paid
                  FROM classes c CROSS JOIN params p LEFT JOIN fees f ON f.class_id = c.id
                 WHERE c.academic_year_id = p.year_id AND (p.class_id IS NULL OR c.id = p.class_id)
                 GROUP BY c.id, c.name
            )
            SELECT
                (SELECT COUNT(*) FROM enrolled WHERE class_year <> enrollment_year)
                + (SELECT COUNT(*) FROM fees CROSS JOIN params p
                    WHERE amount_paid > amount_due OR amount_due < 0 OR amount_paid < 0
                       OR status NOT IN ('pending', 'partial', 'paid', 'overdue')
                       OR (status = 'pending' AND amount_paid <> 0)
                       OR (status = 'partial' AND (amount_paid = 0 OR amount_paid >= amount_due))
                       OR (status = 'paid' AND amount_paid <> amount_due)
                       OR (status = 'overdue' AND (due_date IS NULL OR due_date >= p.today OR amount_paid >= amount_due)))
                + (SELECT COUNT(*) FROM payments pay JOIN enrolled e ON e.id = pay.enrollment_id
                    WHERE pay.status IN ('succeeded', 'refunded')
                      AND (pay.paid_at IS NULL OR pay.amount <= 0 OR pay.amount <>
                        (SELECT COALESCE(SUM(a.amount::bigint), 0) FROM payment_allocations a WHERE a.payment_id = pay.id)
                        OR EXISTS (SELECT 1 FROM payment_allocations a JOIN student_fees f ON f.id = a.student_fee_id
                                   WHERE a.payment_id = pay.id AND f.enrollment_id <> pay.enrollment_id)))
                + (SELECT COUNT(*) FROM fees f WHERE NOT EXISTS (
                        SELECT 1 FROM payment_allocations a JOIN refunds r ON r.payment_id = a.payment_id
                         WHERE a.student_fee_id = f.id AND r.status = 'processed')
                    AND f.amount_paid <> (SELECT COALESCE(SUM(a.amount::bigint), 0)
                          FROM payment_allocations a WHERE a.student_fee_id = f.id))
                + (SELECT COUNT(*) FROM refunds r JOIN payments pay ON pay.id = r.payment_id
                    JOIN enrolled e ON e.id = pay.enrollment_id
                   WHERE r.status = 'processed' AND pay.status NOT IN ('succeeded', 'refunded'))
                + (SELECT COUNT(*) FROM selected_allocations WHERE enrollment_id <> payment_enrollment
                       OR payment_status NOT IN ('succeeded', 'refunded') OR paid_at IS NULL)
                + (SELECT COUNT(*) FROM payment_details WHERE missing_refund_date > 0 OR all_amount <> payment_amount
                       OR refunds > payment_amount OR (refunds > 0 AND selected_amount <> all_amount)
                       OR (payment_status = 'refunded' AND refunds <> payment_amount)
                       OR (payment_status = 'succeeded' AND refunds = payment_amount))
                + (SELECT COUNT(*) FROM method_sums WHERE amount < 0)
                + (SELECT COUNT(*) FROM class_sums WHERE amount_paid > amount_due)
                + CASE WHEN (SELECT COALESCE(SUM(amount_paid::bigint), 0) FROM fees)
                       <> (SELECT COALESCE(SUM(amount), 0) FROM method_sums) THEN 1 ELSE 0 END AS anomalies,
                (SELECT COALESCE(SUM(amount_due::bigint), 0) FROM fees) AS amount_due,
                (SELECT COALESCE(SUM(amount_paid::bigint), 0) FROM fees) AS amount_paid,
                (SELECT COALESCE(SUM(amount_due::bigint - amount_paid::bigint), 0) FROM fees WHERE status = 'overdue') AS amount_overdue,
                (SELECT COUNT(DISTINCT student_id) FROM fees WHERE status = 'overdue') AS students_overdue,
                (SELECT COUNT(DISTINCT e.student_id) FROM enrolled e CROSS JOIN params p
                   WHERE (p.date_from IS NULL AND p.date_to IS NULL) OR EXISTS (SELECT 1 FROM fees f WHERE f.enrollment_id = e.id)) AS enrolled_students,
                (SELECT COALESCE(SUM(r.amount::bigint), 0) FROM refunds r
                   JOIN selected_payments sp ON sp.payment_id = r.payment_id CROSS JOIN params p
                  WHERE r.status = 'processed' AND (p.date_from IS NULL OR r.processed_at >= (p.date_from::timestamp AT TIME ZONE 'Africa/Porto-Novo') AT TIME ZONE 'UTC')
                    AND (p.date_to IS NULL OR r.processed_at < ((p.date_to + 1)::timestamp AT TIME ZONE 'Africa/Porto-Novo') AT TIME ZONE 'UTC')) AS refunds_processed,
                COALESCE((SELECT json_object_agg(method, amount) FROM method_sums), '{}'::json) AS by_method,
                COALESCE((SELECT json_object_agg(kind, amount) FROM kind_sums), '{}'::json) AS by_fee_kind,
                COALESCE((SELECT json_agg(row_to_json(x) ORDER BY x.class_name, x.class_id) FROM class_sums x), '[]'::json) AS classes
            SQL, [$filters['academic_year_id'], $filters['class_id'], $filters['from'], $filters['to'], $today]);

        if ((int) $row->anomalies !== 0) {
            throw new ServiceUnavailableHttpException(null, 'Données financières incohérentes ou remboursement non ventilable ; statistiques indisponibles.');
        }

        $due = $this->amount($row->amount_due);
        $paid = $this->amount($row->amount_paid);
        $classes = json_decode($row->classes, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        foreach ($classes as &$class) {
            $class['amount_due'] = $this->amount($class['amount_due']);
            $class['amount_paid'] = $this->amount($class['amount_paid']);
            $class['collection_rate'] = $class['amount_due'] === 0 ? 0.0 : $class['amount_paid'] / $class['amount_due'];
        }
        unset($class);

        return [
            'overview' => [
                'amount_due' => $due,
                'amount_paid' => $paid,
                'collection_rate' => $due === 0 ? 0.0 : $paid / $due,
                'amount_overdue' => $this->amount($row->amount_overdue),
                'students_overdue' => (int) $row->students_overdue,
                'enrolled_students' => (int) $row->enrolled_students,
                'refunds_processed' => $this->amount($row->refunds_processed),
                'by_method' => $this->amountMap($row->by_method),
                'by_fee_kind' => $this->amountMap($row->by_fee_kind),
            ],
            'classes' => $classes,
        ];
    }

    /** Cash events are grouped by their own local date: paid_at or processed_at. */
    public function timeline(array $filters): array
    {
        $row = DB::selectOne(<<<'SQL'
            WITH params AS (
                SELECT ?::bigint AS year_id, ?::bigint AS class_id,
                       ?::date AS date_from, ?::date AS date_to, ?::text AS granularity
            ), selected_payments AS (
                SELECT pay.id, pay.enrollment_id, pay.amount, pay.status, pay.method, pay.paid_at,
                       e.academic_year_id AS enrollment_year, c.academic_year_id AS class_year,
                       (SELECT COALESCE(SUM(a.amount::bigint), 0) FROM payment_allocations a
                          JOIN student_fees f ON f.id = a.student_fee_id
                         WHERE a.payment_id = pay.id AND f.status <> 'waived') AS selected_amount,
                       (SELECT COALESCE(SUM(a.amount::bigint), 0) FROM payment_allocations a WHERE a.payment_id = pay.id) AS all_amount,
                       (SELECT COUNT(*) FROM payment_allocations a JOIN student_fees f ON f.id = a.student_fee_id
                         WHERE a.payment_id = pay.id AND f.enrollment_id <> pay.enrollment_id) AS wrong_enrollment,
                       (SELECT COALESCE(SUM(r.amount::bigint), 0) FROM refunds r WHERE r.payment_id = pay.id AND r.status = 'processed') AS refunds,
                       (SELECT COUNT(*) FROM refunds r WHERE r.payment_id = pay.id AND r.status = 'processed' AND r.processed_at IS NULL) AS missing_refund_date
                  FROM payments pay JOIN enrollments e ON e.id = pay.enrollment_id
                  JOIN classes c ON c.id = e.class_id CROSS JOIN params p
                 WHERE e.academic_year_id = p.year_id AND (p.class_id IS NULL OR e.class_id = p.class_id)
                   AND pay.status IN ('succeeded', 'refunded')
            ), events AS (
                SELECT sp.id, sp.method, sp.selected_amount AS amount, true AS is_payment,
                       (sp.paid_at AT TIME ZONE 'UTC' AT TIME ZONE 'Africa/Porto-Novo')::date AS event_date
                  FROM selected_payments sp WHERE sp.selected_amount > 0 AND sp.paid_at IS NOT NULL
                UNION ALL
                SELECT sp.id, sp.method, -r.amount::bigint AS amount, false AS is_payment,
                       (r.processed_at AT TIME ZONE 'UTC' AT TIME ZONE 'Africa/Porto-Novo')::date AS event_date
                  FROM selected_payments sp JOIN refunds r ON r.payment_id = sp.id
                 WHERE sp.selected_amount > 0 AND r.status = 'processed' AND r.processed_at IS NOT NULL
            ), filtered AS (
                SELECT date_trunc(p.granularity, e.event_date::timestamp)::date AS period,
                       e.method, e.amount, e.id, e.is_payment
                  FROM events e CROSS JOIN params p
                 WHERE (p.date_from IS NULL OR e.event_date >= p.date_from)
                   AND (p.date_to IS NULL OR e.event_date <= p.date_to)
            ), methods AS (
                SELECT period, method, SUM(amount) AS amount FROM filtered GROUP BY period, method
            ), periods AS (
                SELECT f.period, SUM(f.amount) AS amount,
                       COUNT(DISTINCT f.id) FILTER (WHERE f.is_payment) AS count,
                       (SELECT json_object_agg(m.method, m.amount) FROM methods m WHERE m.period = f.period) AS by_method
                  FROM filtered f GROUP BY f.period
            )
            SELECT
                (SELECT COUNT(*) FROM selected_payments WHERE paid_at IS NULL OR amount <= 0
                       OR all_amount <> amount OR wrong_enrollment > 0 OR missing_refund_date > 0
                       OR enrollment_year <> class_year OR refunds > amount
                       OR (refunds > 0 AND selected_amount <> all_amount)
                       OR (status = 'refunded' AND refunds <> amount)
                       OR (status = 'succeeded' AND refunds = amount))
                + (SELECT COUNT(*) FROM refunds r JOIN payments pay ON pay.id = r.payment_id
                    JOIN enrollments e ON e.id = pay.enrollment_id CROSS JOIN params p
                   WHERE r.status = 'processed' AND pay.status NOT IN ('succeeded', 'refunded')
                     AND e.academic_year_id = p.year_id AND (p.class_id IS NULL OR e.class_id = p.class_id))
                + (SELECT COUNT(*) FROM methods WHERE amount < 0)
                + (SELECT COUNT(*) FROM periods WHERE amount < 0) AS anomalies,
                COALESCE((SELECT json_agg(row_to_json(x) ORDER BY x.period) FROM periods x), '[]'::json) AS data
            SQL, [$filters['academic_year_id'], $filters['class_id'], $filters['from'], $filters['to'], $filters['granularity']]);

        if ((int) $row->anomalies !== 0) {
            // The current OpenAPI Amount cannot represent a negative net period.
            throw new ServiceUnavailableHttpException(null, 'Données financières incohérentes ou période nette négative ; série indisponible.');
        }

        $data = json_decode($row->data, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        foreach ($data as &$point) {
            $point['amount'] = $this->amount($point['amount']);
            $point['count'] = (int) $point['count'];
            $point['by_method'] = $this->amountMap(json_encode($point['by_method'], JSON_THROW_ON_ERROR));
        }
        unset($point);

        return ['data' => $data];
    }

    private function amount(int|string $value): int
    {
        $text = (string) $value;
        $max = PHP_INT_SIZE >= 8 ? '9007199254740991' : (string) PHP_INT_MAX; // Exact in PHP and the JavaScript dashboard.
        if (! ctype_digit($text) || strlen($text) > strlen($max)
            || (strlen($text) === strlen($max) && strcmp($text, $max) > 0)) {
            throw new ServiceUnavailableHttpException(null, 'Montant statistique hors plage ; rapport indisponible.');
        }

        return (int) $text;
    }

    private function amountMap(string $json): object
    {
        $map = json_decode($json, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        foreach ($map as $key => $value) {
            $map[$key] = $this->amount($value);
        }

        return (object) $map;
    }
}
