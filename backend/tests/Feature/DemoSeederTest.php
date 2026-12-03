<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Student;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * US-11 : données de démo.
 * Critères : 2 années (une seule en cours), 6 classes par année, 150 élèves inscrits sur l'année en cours,
 * chacun avec au moins un parent et exactement un payeur.
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
    }

    public function test_deux_annees_dont_une_seule_en_cours(): void
    {
        $this->assertSame(['2025-2026', '2026-2027'], AcademicYear::query()->orderBy('label')->pluck('label')->all());
        $this->assertSame('2026-2027', AcademicYear::query()->where('is_current', true)->sole()->label);
    }

    public function test_six_classes_par_annee(): void
    {
        foreach (AcademicYear::all() as $year) {
            $this->assertSame(DemoSeeder::LEVELS, $year->classes()->orderBy('id')->pluck('level')->all());
        }
    }

    public function test_150_eleves_repartis_sur_les_classes_de_l_annee_en_cours(): void
    {
        $currentYear = AcademicYear::query()->where('is_current', true)->sole();

        $this->assertSame(150, Student::count());
        $this->assertSame(150, Enrollment::query()->whereBelongsTo($currentYear)->where('status', 'confirmed')->count());

        foreach (SchoolClass::query()->whereBelongsTo($currentYear)->get() as $class) {
            $this->assertSame(DemoSeeder::STUDENTS_PER_CLASS, $class->enrollments()->count(), $class->name);
        }
    }

    public function test_les_anciens_eleves_etaient_un_niveau_plus_bas_l_an_dernier(): void
    {
        $student = Student::query()
            ->whereHas('enrollments.schoolClass', fn ($query) => $query->where('level', '3e')->whereHas('academicYear', fn ($year) => $year->where('is_current', true)))
            ->firstOrFail();

        $previous = $student->enrollments()->whereHas('academicYear', fn ($year) => $year->where('is_current', false))->sole();

        $this->assertSame('4e', $previous->schoolClass->level);
    }

    public function test_chaque_eleve_a_un_parent_et_un_seul_payeur(): void
    {
        foreach (Student::with('guardians')->get() as $student) {
            $this->assertNotEmpty($student->guardians, $student->matricule);
            $this->assertCount(1, $student->guardians->where('pivot.is_payer', true), $student->matricule);
        }
    }

    public function test_les_parents_ont_un_numero_momo_beninois(): void
    {
        foreach (Guardian::pluck('phone_momo') as $phone) {
            $this->assertMatchesRegularExpression('/^\+22901\d{8}$/', $phone);
        }
    }

    public function test_un_second_lancement_est_refuse_sans_rien_dupliquer(): void
    {
        try {
            $this->seed(DemoSeeder::class);
            $this->fail('Le second lancement aurait dû être refusé.');
        } catch (RuntimeException) {
            $this->assertSame(150, Student::count());
        }
    }
}
