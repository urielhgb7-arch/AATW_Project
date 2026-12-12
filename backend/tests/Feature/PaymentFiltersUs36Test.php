<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class PaymentFiltersUs36Test extends TestCase
{
    use RefreshDatabase { refreshDatabase as private refreshLaravelDatabase; }

    public function refreshDatabase(): void
    {
        DisposablePostgres::verify();
        $this->refreshLaravelDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function user(?string $role): User
    {
        $user = User::factory()->create();
        if ($role !== null) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function api(?User $user, array $query = [])
    {
        Auth::forgetGuards();
        $headers = $user ? ['Authorization' => 'Bearer '.$user->createToken('us36')->plainTextToken] : [];

        return $this->getJson('/api/v1/payments'.($query ? '?'.http_build_query($query) : ''), $headers);
    }

    public function test_filters_are_combinable_paginated_and_use_local_creation_date(): void
    {
        $a = Enrollment::factory()->create();
        $b = Enrollment::factory()->create();
        $a->student->update(['first_name' => 'Alice', 'last_name' => 'Soleil', 'matricule' => 'A%1']);
        $b->student->update(['first_name' => 'Bob', 'last_name' => 'Lune', 'matricule' => 'B_2']);
        $one = Payment::factory()->create(['enrollment_id' => $a->id, 'method' => 'cash',
            'status' => PaymentStatus::Succeeded, 'created_at' => '2026-12-31 23:30:00']);
        $two = Payment::factory()->create(['enrollment_id' => $a->id, 'method' => 'momo',
            'status' => PaymentStatus::Pending, 'created_at' => '2027-01-01 22:59:00']);
        Payment::factory()->create(['enrollment_id' => $b->id, 'method' => 'cash',
            'status' => PaymentStatus::Succeeded, 'created_at' => '2027-01-01 23:00:00']);
        $admin = $this->user('admin');
        $this->api($admin, ['from' => '2027-01-01', 'to' => '2027-01-01', 'per_page' => 1])
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.uuid', $two->uuid);
        $this->api($admin, ['from' => '2027-01-01', 'to' => '2027-01-01', 'per_page' => 1, 'page' => 2])
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.uuid', $one->uuid);
        $this->api($admin, ['q' => 'Alice Soleil', 'status' => 'succeeded', 'method' => 'cash',
            'class_id' => $a->class_id])->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.uuid', $one->uuid);
        $this->api($admin, ['q' => '%', 'status' => 'succeeded'])->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.uuid', $one->uuid);
        $this->api($admin, ['q' => '_'])->assertOk()->assertJsonPath('meta.total', 1);
        $this->api($admin, ['q' => '\\'])->assertOk()->assertJsonPath('meta.total', 0);
        $this->api($admin, ['status' => 'unknown'])->assertUnprocessable();
        $this->api($admin, ['method' => 'unknown'])->assertUnprocessable();
        $this->api($admin, ['per_page' => 101])->assertUnprocessable();
        $this->api($admin, ['from' => '2027-01-02', 'to' => '2027-01-01'])->assertUnprocessable();
        $this->api($admin, ['q' => "A\0B"])->assertUnprocessable();
    }

    public function test_parent_scope_applies_before_search_and_pagination(): void
    {
        $a = Enrollment::factory()->create();
        $b = Enrollment::factory()->create();
        $a->student->update(['first_name' => 'Alice', 'last_name' => 'Soleil']);
        $b->student->update(['first_name' => 'Bob', 'last_name' => 'Lune']);
        $ga = $this->user('guardian');
        $gb = $this->user('guardian');
        Guardian::factory()->create(['user_id' => $ga->id])->students()->attach($a->student_id);
        Guardian::factory()->create(['user_id' => $gb->id])->students()->attach($b->student_id);
        $paymentA = Payment::factory()->create(['enrollment_id' => $a->id, 'method' => 'cash', 'status' => PaymentStatus::Succeeded]);
        Payment::factory()->create(['enrollment_id' => $b->id, 'method' => 'cash', 'status' => PaymentStatus::Succeeded]);
        $this->api(null)->assertUnauthorized();
        $this->api($this->user(null))->assertForbidden();
        $this->api($ga, ['method' => 'cash', 'per_page' => 1])->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.uuid', $paymentA->uuid);
        $this->api($ga, ['q' => 'Bob', 'method' => 'cash', 'page' => 1])->assertOk()->assertJsonPath('meta.total', 0)->assertJsonCount(0, 'data');
        $this->api($gb, ['q' => 'Alice'])->assertOk()->assertJsonPath('meta.total', 0);
        $this->api($this->user('guardian'))->assertOk()->assertJsonPath('meta.total', 0);
    }
}
