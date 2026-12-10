<?php

namespace Tests\Feature\Security;

use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * US-33 : l'argent ne peut pas être négatif, même en écrivant directement en base.
 * Critère : un paiement de montant négatif est refusé par la contrainte payments_amount_non_negative.
 *
 * Le montant nul et le solde insuffisant ne sont pas refaits ici : ils sont couverts par
 * PaymentAllocatorTest (test_no_fees_or_zero_payment_is_rejected_without_changes,
 * test_insufficient_balance_does_not_record_a_partial_allocation_or_success).
 */
class AmountIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_negative_amount_is_refused_by_the_database(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/payments_amount_non_negative/');

        Payment::factory()->create(['amount' => -1]);
    }

    public function test_a_zero_amount_is_still_accepted_by_the_database_constraint(): void
    {
        // La contrainte dit « >= 0 » : le refus du zéro est une règle métier de la répartition,
        // déjà testée dans PaymentAllocatorTest, pas une contrainte de la base.
        $payment = Payment::factory()->create(['amount' => 0]);

        $this->assertSame(0, $payment->fresh()->amount);
    }
}
