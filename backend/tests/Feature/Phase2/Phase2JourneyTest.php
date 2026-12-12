<?php

namespace Tests\Feature\Phase2;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\UsesReferenceTestDatabase;
use Tests\TestCase;

/**
 * US-22 : le parcours de paramétrage de la phase 2, de bout en bout, en HTTP et en admin.
 * Critères : année courante → classes → types de frais (inscription, scolarité, frais généraux
 * obligatoires et un facultatif) → montants → plan de tranches 33,33 / 33,33 / 33,34 ; les listes
 * relues rendent les mêmes identifiants et la somme des tranches fait 100 %.
 *
 * Le volet élève → inscription → confirmation → relevé attend US-13, US-14 et US-15 (voir « Bloqué »).
 */
class Phase2JourneyTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }
    use UsesReferenceTestDatabase;

    private const LEVEL = '6e';

    private string $adminToken;

    public function refreshDatabase(): void
    {
        $this->assertReferenceTestConnection();
        $this->refreshLaravelDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->adminToken = $user->createToken('test')->plainTextToken;
    }

    public function test_reference_journey_chains_ids_and_splits_the_year_into_three_installments(): void
    {
        // 1. L'année scolaire en cours.
        $year = $this->api('POST', 'academic-years', [
            'label' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ])->assertCreated()->json();

        $this->assertTrue($year['is_current']);
        $yearId = $year['id'];

        // 2. Une classe de 6e rattachée à cette année.
        $class = $this->api('POST', 'classes', [
            'academic_year_id' => $yearId,
            'name' => '6e A',
            'level' => self::LEVEL,
            'capacity' => 40,
        ])->assertCreated()->json();

        $this->assertSame($yearId, $class['academic_year_id']);
        $this->assertSame(0, $class['enrolled_count']);

        // 3. Les types de frais : deux obligatoires et deux généraux dont un facultatif.
        $feeTypes = [];
        foreach ([
            ['code' => 'INSCRIPTION', 'label' => 'Frais d’inscription', 'kind' => 'registration', 'is_mandatory' => true],
            ['code' => 'SCOLARITE', 'label' => 'Scolarité', 'kind' => 'tuition', 'is_mandatory' => true],
            ['code' => 'CANTINE', 'label' => 'Cantine', 'kind' => 'general', 'is_mandatory' => true],
            ['code' => 'TRANSPORT', 'label' => 'Transport', 'kind' => 'general', 'is_mandatory' => false],
        ] as $input) {
            $feeTypes[$input['code']] = $this->api('POST', 'fee-types', $input)->assertCreated()->json();
        }

        $this->assertFalse($feeTypes['TRANSPORT']['is_mandatory']);
        $this->assertSame('general', $feeTypes['TRANSPORT']['kind']);

        // 4. Les montants de l'année pour le niveau 6e.
        $amounts = ['INSCRIPTION' => 25000, 'SCOLARITE' => 150000, 'CANTINE' => 45000, 'TRANSPORT' => 30000];
        $schedules = [];
        foreach ($amounts as $code => $amount) {
            $schedules[$code] = $this->api('POST', 'fee-schedules', [
                'fee_type_id' => $feeTypes[$code]['id'],
                'level' => self::LEVEL,
                'academic_year_id' => $yearId,
                'amount' => $amount,
            ])->assertCreated()->json();

            $this->assertSame($amount, $schedules[$code]['amount']);
            $this->assertSame($feeTypes[$code]['id'], $schedules[$code]['fee_type_id']);
        }

        // 5. Le plan de tranches : la totalité de l'année en trois versements.
        $plan = $this->api('POST', 'installment-plans', [
            'academic_year_id' => $yearId,
            'level' => self::LEVEL,
            'installments' => [
                ['rank' => 1, 'percentage' => 33.33, 'due_date' => '2026-10-15'],
                ['rank' => 2, 'percentage' => 33.33, 'due_date' => '2027-01-15'],
                ['rank' => 3, 'percentage' => 33.34, 'due_date' => '2027-04-15'],
            ],
        ])->assertCreated()->json();

        $this->assertCount(3, $plan['data']);

        // 6. Relire les listes et vérifier que les identifiants s'enchaînent.
        $years = $this->api('GET', 'academic-years')->assertOk()->json('data');
        $this->assertContains($yearId, array_column($years, 'id'));

        $classes = $this->api('GET', 'classes?academic_year_id='.$yearId)->assertOk()->json('data');
        $this->assertSame([$class['id']], array_column($classes, 'id'));
        $this->assertSame($yearId, $classes[0]['academic_year_id']);

        $listedTypes = $this->api('GET', 'fee-types')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(
            array_column($feeTypes, 'id'),
            array_column($listedTypes, 'id'),
        );

        $listedSchedules = $this->api('GET', 'fee-schedules?academic_year_id='.$yearId.'&level='.self::LEVEL)
            ->assertOk()->json('data');
        $this->assertCount(count($schedules), $listedSchedules);

        $amountByType = [];
        foreach ($amounts as $code => $amount) {
            $amountByType[$feeTypes[$code]['id']] = [$code, $amount];
        }
        foreach ($listedSchedules as $schedule) {
            $this->assertArrayHasKey($schedule['fee_type_id'], $amountByType);
            [$code, $amount] = $amountByType[$schedule['fee_type_id']];
            $this->assertSame($amount, $schedule['amount'], $code);
            $this->assertSame($code, $schedule['fee_type']['code']);
            $this->assertSame($yearId, $schedule['academic_year_id']);
        }

        $listedPlan = $this->api('GET', 'installment-plans?academic_year_id='.$yearId.'&level='.self::LEVEL)
            ->assertOk()->json('data');
        $this->assertCount(3, $listedPlan);
        $this->assertSame([1, 2, 3], array_column($listedPlan, 'rank'));

        // La somme des tranches fait exactement 100 %, sans arrondi flottant.
        $sum = array_sum(array_column($listedPlan, 'percentage'));
        $this->assertEqualsWithDelta(100.0, $sum, 1e-9);
        $this->assertSame(['33.33', '33.33', '33.34'], array_map(fn ($item) => number_format($item['percentage'], 2, '.', ''), $listedPlan));

        // Le plan relu désigne la même année et le même niveau que la classe.
        $this->assertSame([$yearId, self::LEVEL], [$listedPlan[0]['academic_year_id'], $listedPlan[0]['level']]);
    }

    private function api(string $method, string $uri, array $data = []): TestResponse
    {
        // Les gardes gardent l'utilisateur en mémoire entre deux requêtes simulées.
        Auth::forgetGuards();

        return $this->json($method, '/api/v1/'.$uri, $data, ['Authorization' => 'Bearer '.$this->adminToken]);
    }
}
