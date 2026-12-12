<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Services\Fees\FeeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * US-14 : génération des tranches de scolarité à la confirmation.
 * La somme des tranches doit être exactement le total dû, en entiers FCFA.
 */
class FeeGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private FeeGenerator $generator;

    private AcademicYear $year;

    private Enrollment $enrollment;

    private FeeType $tuition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->generator = new FeeGenerator;
        $this->year = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create([
            'academic_year_id' => $this->year->id,
            'level' => '6e',
        ]);
        $this->enrollment = Enrollment::factory()->create([
            'academic_year_id' => $this->year->id,
            'class_id' => $class->id,
            'status' => 'pending',
        ]);

        $this->tuition = FeeType::factory()->create([
            'code' => 'SCOL',
            'kind' => 'tuition',
            'is_mandatory' => true,
        ]);
    }

    public function test_la_somme_des_tranches_est_egale_au_total(): void
    {
        $this->schedule(150000);
        $this->plan([
            [1, '33.33'],
            [2, '33.33'],
            [3, '33.34'],
        ]);

        $this->generator->generate($this->enrollment);

        $amounts = $this->tuitionAmounts();

        $this->assertSame([49995, 49995, 50010], $amounts);
        $this->assertSame(150000, array_sum($amounts));
    }

    public function test_la_derniere_tranche_absorbe_le_reste_de_l_arrondi(): void
    {
        $this->schedule(100001);
        $this->plan([
            [1, '33.33'],
            [2, '33.33'],
            [3, '33.34'],
        ]);

        $this->generator->generate($this->enrollment);

        $amounts = $this->tuitionAmounts();

        $this->assertSame([33330, 33330, 33341], $amounts);
        $this->assertSame(100001, array_sum($amounts));
    }

    public function test_un_plan_a_une_seule_tranche_prend_tout_le_total(): void
    {
        $this->schedule(150000);
        $this->plan([
            [1, '100.00'],
        ]);

        $this->generator->generate($this->enrollment);

        $this->assertSame([150000], $this->tuitionAmounts());
    }

    private function schedule(int $amount): void
    {
        FeeSchedule::factory()->create([
            'fee_type_id' => $this->tuition->id,
            'academic_year_id' => $this->year->id,
            'level' => '6e',
            'amount' => $amount,
        ]);
    }

    /**
     * @param  array<int, array{0: int, 1: string}>  $installments
     */
    private function plan(array $installments): void
    {
        foreach ($installments as [$rank, $percentage]) {
            InstallmentPlan::factory()->create([
                'academic_year_id' => $this->year->id,
                'level' => '6e',
                'rank' => $rank,
                'percentage' => $percentage,
                'due_date' => '2026-10-'.str_pad((string) $rank, 2, '0', STR_PAD_LEFT),
            ]);
        }
    }

    /**
     * @return array<int, int>
     */
    private function tuitionAmounts(): array
    {
        return StudentFee::query()
            ->where('enrollment_id', $this->enrollment->id)
            ->where('fee_type_id', $this->tuition->id)
            ->whereNotNull('installment_rank')
            ->orderBy('installment_rank')
            ->pluck('amount_due')
            ->map(fn ($amount) => (int) $amount)
            ->all();
    }
}
