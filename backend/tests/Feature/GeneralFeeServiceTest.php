<?php

namespace Tests\Feature;

use App\Enums\StudentFeeStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Services\Fees\GeneralFeeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

/**
 * US-16 : frais généraux facultatifs cochés à l'inscription.
 * Critères : frais facultatifs du niveau proposés ; ceux cochés deviennent des
 * lignes de frais ; les obligatoires sont toujours ajoutés.
 */
class GeneralFeeServiceTest extends TestCase
{
    use RefreshDatabase;

    private GeneralFeeService $service;

    private AcademicYear $year;

    private Enrollment $enrollment;

    private FeeType $canteen;

    private FeeType $transport;

    private FeeType $insurance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new GeneralFeeService;
        $this->year = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $this->year->id, 'level' => '6e']);
        $this->enrollment = Enrollment::factory()->create([
            'academic_year_id' => $this->year->id,
            'class_id' => $class->id,
            'status' => 'pending',
        ]);

        $this->canteen = $this->generalFee('CANTINE', 'Cantine', false, 45000);
        $this->transport = $this->generalFee('TRANSPORT', 'Transport', false, 60000);
        $this->insurance = $this->generalFee('ASSURANCE', 'Assurance', true, 5000);
    }

    public function test_seuls_les_frais_generaux_facultatifs_du_niveau_et_de_l_annee_sont_proposes(): void
    {
        $tuition = FeeType::factory()->create(['code' => 'SCOL', 'kind' => 'tuition', 'is_mandatory' => false]);
        FeeSchedule::factory()->create(['fee_type_id' => $tuition->id, 'academic_year_id' => $this->year->id, 'level' => '6e']);
        $otherLevel = $this->generalFee('ETUDE', 'Étude', false, 10000, '5e');
        $otherYear = FeeType::factory()->create(['code' => 'SORTIE', 'kind' => 'general', 'is_mandatory' => false]);
        FeeSchedule::factory()->create(['fee_type_id' => $otherYear->id, 'level' => '6e']);

        $proposed = $this->service->optionalFeesFor($this->year->id, '6e');

        $this->assertSame(['Cantine', 'Transport'], $proposed->map(fn ($s) => $s->feeType->label)->all());
        $this->assertSame([45000, 60000], $proposed->pluck('amount')->all());
        $this->assertNotContains($otherLevel->id, $proposed->pluck('fee_type_id')->all());
        $this->assertSame(['Assurance'], $this->service->mandatoryFeesFor($this->year->id, '6e')
            ->map(fn ($s) => $s->feeType->label)->all());
    }

    public function test_les_frais_coches_et_les_obligatoires_deviennent_des_lignes_de_frais(): void
    {
        $this->service->selectOptionalFees($this->enrollment, [$this->canteen->id]);

        $lines = $this->service->generateGeneralFeeLines($this->enrollment, CarbonImmutable::parse('2026-10-15'));

        $this->assertCount(2, $lines);
        $billed = StudentFee::query()->where('enrollment_id', $this->enrollment->id)->get()->keyBy('fee_type_id');
        $this->assertSame(45000, $billed[$this->canteen->id]->amount_due);
        $this->assertSame(5000, $billed[$this->insurance->id]->amount_due);
        $this->assertFalse($billed->has($this->transport->id), 'Un frais facultatif non coché ne doit pas être facturé.');
        $this->assertNull($billed[$this->canteen->id]->installment_rank);
        $this->assertSame('2026-10-15', $billed[$this->canteen->id]->due_date->toDateString());
        $this->assertSame(StudentFeeStatus::Pending, $billed[$this->canteen->id]->status);
    }

    public function test_les_frais_obligatoires_sont_ajoutes_meme_sans_aucun_choix(): void
    {
        $this->service->selectOptionalFees($this->enrollment, []);

        $lines = $this->service->generateGeneralFeeLines($this->enrollment);

        $this->assertSame([$this->insurance->id], $lines->pluck('fee_type_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_un_frais_obligatoire_coche_n_est_facture_qu_une_fois(): void
    {
        $this->service->selectOptionalFees($this->enrollment, [$this->insurance->id, $this->canteen->id, $this->canteen->id]);

        $this->service->generateGeneralFeeLines($this->enrollment);

        $this->assertSame(2, StudentFee::query()->where('enrollment_id', $this->enrollment->id)->count());
        $this->assertSame([$this->canteen->id], $this->enrollment->optionalFeeTypes()->pluck('fee_types.id')
            ->map(fn ($id) => (int) $id)->all());
    }

    public function test_un_nouveau_choix_remplace_le_precedent(): void
    {
        $this->service->selectOptionalFees($this->enrollment, [$this->canteen->id, $this->transport->id]);
        $this->service->selectOptionalFees($this->enrollment, [$this->transport->id]);

        $this->assertSame([$this->transport->id], $this->enrollment->optionalFeeTypes()->pluck('fee_types.id')
            ->map(fn ($id) => (int) $id)->all());
    }

    public function test_la_generation_est_idempotente(): void
    {
        $this->service->selectOptionalFees($this->enrollment, [$this->canteen->id]);

        $this->service->generateGeneralFeeLines($this->enrollment);
        $second = $this->service->generateGeneralFeeLines($this->enrollment);

        $this->assertCount(0, $second);
        $this->assertSame(2, StudentFee::query()->where('enrollment_id', $this->enrollment->id)->count());
    }

    public function test_un_frais_hors_niveau_hors_nature_ou_inconnu_est_refuse(): void
    {
        $tuition = FeeType::factory()->create(['code' => 'SCOL', 'kind' => 'tuition', 'is_mandatory' => false]);
        FeeSchedule::factory()->create(['fee_type_id' => $tuition->id, 'academic_year_id' => $this->year->id, 'level' => '6e']);
        $otherLevel = $this->generalFee('ETUDE', 'Étude', false, 10000, '5e');

        try {
            $this->service->selectOptionalFees($this->enrollment, [$this->canteen->id, $tuition->id, $otherLevel->id, 999999, 'abc']);
            $this->fail('Une ValidationException était attendue.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['optional_fee_type_ids.1', 'optional_fee_type_ids.2', 'optional_fee_type_ids.3', 'optional_fee_type_ids.4'],
                array_keys($exception->errors()),
            );
        }

        $this->assertSame(0, $this->enrollment->optionalFeeTypes()->count(), 'Un choix invalide ne doit rien enregistrer.');
    }

    public function test_le_choix_est_refuse_apres_la_confirmation(): void
    {
        $this->enrollment->update(['status' => 'confirmed']);

        $this->expectException(ConflictHttpException::class);

        $this->service->selectOptionalFees($this->enrollment, [$this->canteen->id]);
    }

    public function test_un_frais_general_peut_etre_ajoute_apres_la_confirmation(): void
    {
        $this->enrollment->update(['status' => 'confirmed']);

        $line = $this->service->addGeneralFee($this->enrollment, $this->transport->id, CarbonImmutable::parse('2026-11-05'));

        $this->assertSame(60000, $line->amount_due);
        $this->assertSame((int) $this->transport->id, (int) $line->fee_type_id);
        $this->assertSame('2026-11-05', $line->fresh()->due_date->toDateString());
    }

    public function test_un_frais_deja_facture_ne_peut_pas_etre_ajoute_une_seconde_fois(): void
    {
        $this->service->addGeneralFee($this->enrollment, $this->transport->id);

        $this->expectException(ValidationException::class);

        $this->service->addGeneralFee($this->enrollment, $this->transport->id);
    }

    public function test_aucun_frais_ne_peut_etre_ajoute_a_une_inscription_annulee(): void
    {
        $this->enrollment->update(['status' => 'cancelled']);

        $this->expectException(ValidationException::class);

        $this->service->addGeneralFee($this->enrollment, $this->transport->id);
    }

    private function generalFee(string $code, string $label, bool $mandatory, int $amount, string $level = '6e'): FeeType
    {
        $type = FeeType::factory()->create([
            'code' => $code,
            'label' => $label,
            'kind' => GeneralFeeService::KIND_GENERAL,
            'is_mandatory' => $mandatory,
        ]);

        FeeSchedule::factory()->create([
            'fee_type_id' => $type->id,
            'academic_year_id' => $this->year->id,
            'level' => $level,
            'amount' => $amount,
        ]);

        return $type;
    }
}
