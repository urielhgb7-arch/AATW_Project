<?php

namespace Tests\Feature;

use App\Services\Payments\ReceiptNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class ReceiptNumberGeneratorTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }

    public function refreshDatabase(): void
    {
        DisposablePostgres::verify();
        $this->refreshLaravelDatabase();
    }

    public function test_premier_numero_de_l_annee_est_000001(): void
    {
        $number = app(ReceiptNumberGenerator::class)->next(2026);

        $this->assertSame('2026-000001', $number);
    }

    public function test_incremente_sans_trou(): void
    {
        $generator = app(ReceiptNumberGenerator::class);

        $this->assertSame('2026-000001', $generator->next(2026));
        $this->assertSame('2026-000002', $generator->next(2026));
        $this->assertSame('2026-000003', $generator->next(2026));
    }

    public function test_annee_differente_repart_de_000001(): void
    {
        $generator = app(ReceiptNumberGenerator::class);

        $generator->next(2026);
        $generator->next(2026);

        $this->assertSame('2027-000001', $generator->next(2027));
        $this->assertSame('2026-000003', $generator->next(2026));
    }
}
