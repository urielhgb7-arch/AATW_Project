<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Fees\InstallmentPlanService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\UsesReferenceTestDatabase;
use Tests\TestCase;

class ReferencePrecisionTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }
    use UsesReferenceTestDatabase;

    private string $token;

    public function refreshDatabase(): void
    {
        $this->assertReferenceTestConnection();
        $this->refreshLaravelDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $admin = User::factory()->create(['role' => null]);
        $admin->assignRole('admin');
        $this->token = $admin->createToken('precision-test')->plainTextToken;
    }

    public function test_equivalent_json_decimals_survive_http_database_and_the_paginated_response(): void
    {
        $year = AcademicYear::factory()->create();
        $level = '6e "percentage": 100';
        $response = $this->postRaw($year->id, $level, ['33.330', '33.33', '33.3400'])
            ->assertCreated()->assertJsonCount(3, 'data');
        $this->assertStringContainsString('"percentage":33.33', $response->getContent());
        $this->assertStringContainsString('"percentage":33.34', $response->getContent());
        $this->assertStringNotContainsString('"percentage":"', $response->getContent());
        $this->assertSame(['33.33', '33.33', '33.34'], InstallmentPlan::query()->where('academic_year_id', $year->id)->orderBy('rank')->pluck('percentage')->all());
        $this->assertTrue((bool) DB::scalar('SELECT SUM(percentage) = 100 FROM installment_plans WHERE academic_year_id = ?', [$year->id]));
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM installment_plans WHERE academic_year_id = ? AND scale(percentage) > 2', [$year->id]));

        Auth::forgetGuards();
        $list = $this->getJson('/api/v1/installment-plans?academic_year_id='.$year->id.'&per_page=1&page=3', ['Authorization' => 'Bearer '.$this->token])->assertOk();
        $this->assertStringContainsString('"percentage":33.34', $list->getContent());
        $list->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.level', $level);
    }

    public function test_scientific_notation_is_accepted_when_its_value_is_a_multiple_of_one_hundredth(): void
    {
        $year = AcademicYear::factory()->create();
        $response = $this->postRaw($year->id, 'notation', ['1e-2', '9.999e1'])->assertCreated();
        $this->assertStringContainsString('"percentage":0.01', $response->getContent());
        $this->assertStringContainsString('"percentage":99.99', $response->getContent());
        $this->assertTrue((bool) DB::scalar('SELECT SUM(percentage) = 100 FROM installment_plans WHERE academic_year_id = ?', [$year->id]));
    }

    public function test_overprecise_values_are_rejected_even_when_the_exact_sum_is_one_hundred(): void
    {
        $year = AcademicYear::factory()->create();
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100']);
        $invalid = [
            ['33.333', '33.333', '33.334'],
            ['0.001', '99.999'],
            ['50.0000000000000000001', '49.9999999999999999999'],
            ['1e-400', '99.'.str_repeat('9', 400)],
            ['100.0000000000000000001'],
            ['1e-16384', '100'],
            ['1e400'],
            ['"100"'],
            ['true'],
            ['0'],
            ['-1'],
        ];
        foreach ($invalid as $numbers) {
            $this->postRaw($year->id, '6e', $numbers)->assertUnprocessable()
                ->assertJsonStructure(['message', 'errors'])->assertJsonValidationErrors('installments.0.percentage');
            $this->assertDatabaseHas('installment_plans', ['id' => $old->id]);
            $this->assertSame(1, InstallmentPlan::query()->where('academic_year_id', $year->id)->where('level', '6e')->count());
        }
    }

    public function test_installments_must_be_a_json_array_not_a_numeric_key_object(): void
    {
        $year = AcademicYear::factory()->create();
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100']);
        $item = '{"rank":1,"percentage":100,"due_date":"2026-10-15"}';
        foreach (['{"0":'.$item.'}', '{}'] as $invalid) {
            $body = '{"academic_year_id":'.$year->id.',"level":"6e","installments":'.$invalid.'}';
            Auth::forgetGuards();
            $this->call('POST', '/api/v1/installment-plans', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
            ], $body)->assertUnprocessable()->assertJsonValidationErrors('installments');
            $this->assertDatabaseHas('installment_plans', ['id' => $old->id]);
            $this->assertSame(1, InstallmentPlan::query()->where('academic_year_id', $year->id)->where('level', '6e')->count());
        }

        $body = '{"academic_year_id":'.$year->id.',"level":"6e","installments":[[]]}';
        Auth::forgetGuards();
        $this->call('POST', '/api/v1/installment-plans', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
        ], $body)->assertUnprocessable()->assertJsonValidationErrors('installments.0');
        $this->assertDatabaseHas('installment_plans', ['id' => $old->id]);
    }

    public function test_json_integer_values_are_normalized_exactly_for_classes_schedules_and_plans(): void
    {
        $year = AcademicYear::factory()->create();
        $type = FeeType::factory()->create();
        $yearId = $year->id;
        $typeId = $type->id;

        $class = $this->requestRaw('POST', '/classes',
            '{"academic_year_id":'.$yearId.'.0,"name":"6e A","level":"6e","capacity":4e1}')
            ->assertCreated();
        $this->assertSame($yearId, $class->json('academic_year_id'));
        $this->assertSame(40, $class->json('capacity'));
        $this->requestRaw('PUT', '/classes/'.$class->json('id'),
            '{"academic_year_id":'.$yearId.'e0,"name":"6e A","level":"6e","capacity":5.0e1}')
            ->assertOk()->assertJsonPath('capacity', 50);

        $schedule = $this->requestRaw('POST', '/fee-schedules',
            '{"academic_year_id":'.$yearId.'e0,"fee_type_id":'.$typeId.'.00,"level":"6e","amount":1.0e2}')
            ->assertCreated();
        $this->assertSame(100, $schedule->json('amount'));
        $this->requestRaw('PUT', '/fee-schedules/'.$schedule->json('id'),
            '{"academic_year_id":'.$yearId.'.00,"fee_type_id":'.$typeId.'e0,"level":"6e","amount":75000.000}')
            ->assertOk()->assertJsonPath('amount', 75000);

        $plan = $this->requestRaw('POST', '/installment-plans',
            '{"academic_year_id":'.$yearId.'.000,"level":"6e","installments":[{"rank":1e0,"percentage":100,"due_date":"2026-10-15"}]}')
            ->assertCreated();
        $this->assertSame(1, $plan->json('data.0.rank'));
        $this->assertSame(100, $plan->json('data.0.percentage'));
        $this->assertDatabaseHas('fee_schedules', ['id' => $schedule->json('id'), 'amount' => 75000]);
        $this->assertDatabaseHas('installment_plans', ['id' => $plan->json('data.0.id'), 'rank' => 1]);

        $free = $this->requestRaw('POST', '/fee-schedules',
            '{"academic_year_id":'.$yearId.',"fee_type_id":'.$typeId.',"level":"gratuit","amount":-0.0}')
            ->assertCreated();
        $this->assertSame(0, $free->json('amount'));
    }

    public function test_fractional_or_out_of_range_json_integers_are_rejected_without_mutation(): void
    {
        $year = AcademicYear::factory()->create();
        $type = FeeType::factory()->create();
        $yearId = $year->id;
        $typeId = $type->id;
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $yearId, 'level' => '6e', 'rank' => 1, 'percentage' => '100']);

        foreach (['1.5', '1.00000000000000000001', '1e-400', '2147483648.0', '"100"', 'true'] as $invalid) {
            $this->requestRaw('POST', '/fee-schedules',
                '{"academic_year_id":'.$yearId.',"fee_type_id":'.$typeId.',"level":"6e","amount":'.$invalid.'}')
                ->assertUnprocessable()->assertJsonValidationErrors('amount');
            $this->assertSame(0, FeeSchedule::query()->count());
        }

        $this->requestRaw('POST', '/classes',
            '{"academic_year_id":'.$yearId.'.00000000000000000001,"name":"6e A","level":"6e"}')
            ->assertUnprocessable()->assertJsonValidationErrors('academic_year_id');
        $this->requestRaw('POST', '/classes',
            '{"academic_year_id":'.$yearId.',"name":"6e A","level":"6e","capacity":40.00000000000000000001}')
            ->assertUnprocessable()->assertJsonValidationErrors('capacity');
        $this->assertSame(0, SchoolClass::query()->count());
        $this->requestRaw('POST', '/fee-schedules',
            '{"academic_year_id":'.$yearId.',"fee_type_id":'.$typeId.'.00000000000000000001,"level":"6e","amount":100}')
            ->assertUnprocessable()->assertJsonValidationErrors('fee_type_id');
        $this->assertSame(0, FeeSchedule::query()->count());

        $this->requestRaw('POST', '/installment-plans',
            '{"academic_year_id":'.$yearId.',"level":"6e","installments":[{"rank":1.00000000000000000001,"percentage":100,"due_date":"2026-10-15"}]}')
            ->assertUnprocessable()->assertJsonValidationErrors('installments.0.rank');
        $this->requestRaw('POST', '/installment-plans',
            '{"academic_year_id":'.$yearId.',"level":"6e","installments":['
            .'{"rank":1.0,"percentage":50,"due_date":"2026-10-15"},'
            .'{"rank":1e0,"percentage":50,"due_date":"2027-01-15"}]}')
            ->assertUnprocessable()->assertJsonValidationErrors('installments.1.rank');
        $this->assertDatabaseHas('installment_plans', ['id' => $old->id]);
        $this->assertSame(1, InstallmentPlan::query()->where('academic_year_id', $yearId)->where('level', '6e')->count());
    }

    public function test_bigint_boundary_is_not_rounded_before_an_existence_check(): void
    {
        $maximum = (string) PHP_INT_MAX;
        DB::table('academic_years')->insert([
            'id' => PHP_INT_MAX, 'label' => 'Année limite', 'start_date' => '2026-09-01',
            'end_date' => '2027-06-30', 'is_current' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $class = $this->requestRaw('POST', '/classes',
            '{"academic_year_id":'.$maximum.'.0,"name":"Limite","level":"6e"}')->assertCreated();
        $this->assertSame(PHP_INT_MAX, $class->json('academic_year_id'));
        $this->requestRaw('POST', '/classes',
            '{"academic_year_id":'.substr((string) PHP_INT_MIN, 1).'.0,"name":"Hors limite","level":"6e"}')
            ->assertUnprocessable()->assertJsonValidationErrors('academic_year_id');
        $this->assertSame(1, SchoolClass::query()->count());
    }

    public function test_the_service_enforces_precision_even_without_an_http_request(): void
    {
        $year = AcademicYear::factory()->create();
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100']);
        try {
            app(InstallmentPlanService::class)->replace($year->id, '6e', [
                ['rank' => 1, 'percentage' => 33.333, 'due_date' => '2026-10-15'],
                ['rank' => 2, 'percentage' => 66.667, 'due_date' => '2027-01-15'],
            ]);
            $this->fail('Values with meaningful precision beyond two decimals must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('installments.0.percentage', $exception->errors());
            $this->assertDatabaseHas('installment_plans', ['id' => $old->id]);
            $this->assertSame(1, InstallmentPlan::query()->where('academic_year_id', $year->id)->where('level', '6e')->count());
        }
    }

    public function test_service_requires_an_integer_rank_when_no_original_json_token_is_available(): void
    {
        $year = AcademicYear::factory()->create();
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100']);
        try {
            app(InstallmentPlanService::class)->replace($year->id, '6e', [
                ['rank' => 1.0, 'percentage' => 100, 'due_date' => '2026-10-15'],
            ]);
            $this->fail('A float received outside HTTP has no exact JSON token to normalize.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('installments.0.rank', $exception->errors());
            $this->assertDatabaseHas('installment_plans', ['id' => $old->id]);
        }
    }

    public function test_original_postgresql_precision_constraint_is_preserved(): void
    {
        $year = AcademicYear::factory()->create();
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM pg_constraint WHERE conname = 'installment_plans_percentage_precision' AND conrelid = 'installment_plans'::regclass"));
        foreach (['33.333', '33.330', '0.001'] as $value) {
            try {
                DB::transaction(fn () => DB::table('installment_plans')->insert([
                    'academic_year_id' => $year->id,
                    'level' => '6e',
                    'rank' => 1,
                    'percentage' => $value,
                    'due_date' => '2026-10-15',
                ]));
                $this->fail('Direct SQL must not bypass the existing precision constraint.');
            } catch (QueryException $exception) {
                $this->assertSame('23514', $exception->errorInfo[0] ?? null);
                $this->assertStringContainsString('installment_plans_percentage_precision', $exception->getMessage());
            }
        }
    }

    public function test_http_accepts_ten_thousand_ranks_and_rejects_oversized_or_duplicate_plans(): void
    {
        $year = AcademicYear::factory()->create();
        $numbers = array_fill(0, 10000, '0.01');
        $response = $this->postRaw($year->id, 'stress', $numbers)->assertCreated()->assertJsonCount(10000, 'data');
        $this->assertSame(10000, $response->json('data.9999.rank'));
        $this->assertTrue((bool) DB::scalar('SELECT SUM(percentage) = 100 FROM installment_plans WHERE academic_year_id = ?', [$year->id]));
        $this->postRaw($year->id, 'stress', array_fill(0, 10001, '0.01'))->assertUnprocessable();
        $this->assertSame(10000, InstallmentPlan::query()->where('academic_year_id', $year->id)->count());

        $items = [];
        for ($rank = 1; $rank <= 10000; $rank++) {
            $items[] = ['rank' => $rank === 10000 ? 1 : $rank, 'percentage' => 0.01, 'due_date' => '2026-10-15'];
        }
        try {
            app(InstallmentPlanService::class)->replace($year->id, 'stress', $items);
            $this->fail('Duplicate ranks must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('installments.9999.rank', $exception->errors());
        }
        $this->assertSame(10000, InstallmentPlan::query()->where('academic_year_id', $year->id)->count());
    }

    private function requestRaw(string $method, string $uri, string $body)
    {
        Auth::forgetGuards();

        return $this->call($method, '/api/v1'.$uri, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
        ], $body);
    }

    private function postRaw(int $yearId, string $level, array $numbers)
    {
        $items = [];
        foreach ($numbers as $index => $number) {
            $items[] = '{"rank":'.($index + 1).',"percentage":'.$number.',"due_date":"2026-10-15"}';
        }
        $body = '{"academic_year_id":'.$yearId.',"level":'.json_encode($level, JSON_THROW_ON_ERROR).',"installments":['.implode(',', $items).']}';
        Auth::forgetGuards();

        return $this->call('POST', '/api/v1/installment-plans', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
        ], $body);
    }
}
