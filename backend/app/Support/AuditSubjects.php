<?php

namespace App\Support;

use App\Models\FeeSchedule;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\StudentFee;

/**
 * US-27 : modèles dont chaque création, modification ou suppression est
 * tracée dans `audit_logs`, avec leur nom court exposé par l'API.
 */
final class AuditSubjects
{
    /** @var array<string, class-string> nom court => modèle */
    public const MAP = [
        'payment' => Payment::class,
        'payment_allocation' => PaymentAllocation::class,
        'refund' => Refund::class,
        'student_fee' => StudentFee::class,
        'fee_schedule' => FeeSchedule::class,
    ];

    /** @return array<int, class-string> */
    public static function models(): array
    {
        return array_values(self::MAP);
    }

    /** Nom court d'un `subject_type` stocké (nom de classe), ou le type tel quel s'il est inconnu. */
    public static function alias(string $subjectType): string
    {
        $alias = array_search($subjectType, self::MAP, true);

        return $alias === false ? $subjectType : $alias;
    }

    /** Nom de classe à partir du nom court reçu en filtre. */
    public static function modelFor(string $alias): ?string
    {
        return self::MAP[$alias] ?? null;
    }
}
