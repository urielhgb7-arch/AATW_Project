<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * US-11 : données de démonstration.
 * 2 années scolaires, 6 classes par année, 150 élèves inscrits sur l'année en cours avec leurs parents.
 * Le tirage est fixé : deux lancements donnent exactement les mêmes données.
 *
 * Lancement sur une base vide : php artisan migrate:fresh --seed
 */
class DemoSeeder extends Seeder
{
    public const PREVIOUS_YEAR = 2025;

    public const CURRENT_YEAR = 2026;

    // Du plus petit au plus grand niveau : un élève monte d'un cran chaque année.
    public const LEVELS = ['6e', '5e', '4e', '3e', '2de', '1re'];

    public const STUDENTS_PER_CLASS = 25;

    private const CLASS_CAPACITY = 40;

    // Âge habituel à la rentrée en 6e ; on ajoute un an par niveau.
    private const AGE_IN_SIXTH = 11;

    private const LAST_NAMES = [
        'Adjovi', 'Agossou', 'Ahouandjinou', 'Akpovi', 'Amoussou', 'Assogba', 'Avocè', 'Azonhoumon',
        'Dossou', 'Gbaguidi', 'Glèlè', 'Hounkpatin', 'Houngbédji', 'Houénou', 'Kiki', 'Kpadonou',
        'Lokossou', 'Sossou', 'Tchibozo', 'Tossou', 'Vodounon', 'Zinsou', 'Zohoun', 'Djossou',
    ];

    private const BOY_NAMES = [
        'Comlan', 'Kokou', 'Sètondji', 'Mahouna', 'Sagbo', 'Yao', 'Kofi', 'Fiacre', 'Romaric',
        'Gildas', 'Ulrich', 'Arnaud', 'Rodrigue', 'Hermann', 'Bienvenu', 'Rachidi', 'Habib', 'Ezéchiel',
    ];

    private const GIRL_NAMES = [
        'Ayélé', 'Adjovi', 'Aïcha', 'Fatoumata', 'Mariam', 'Wassa', 'Kpédétin', 'Sènami', 'Bénédicte',
        'Grâce', 'Larissa', 'Murielle', 'Nafissatou', 'Prisca', 'Rosine', 'Sylvie', 'Yasmine', 'Edwige',
    ];

    private Generator $faker;

    private int $nextMatricule = 1;

    /** @var array<string, true> numéros MoMo déjà attribués */
    private array $usedPhones = [];

    // Haché une seule fois pour tout le seed : hacher 140 fois le même mot de passe le ralentirait inutilement.
    private string $passwordHash;

    // Numéro du dernier compte parent créé, pour parent001@parents.test, parent002@parents.test...
    private int $accountNumber = 0;

    public function run(): void
    {
        // Idempotent : le seeder fonctionne aussi quand il est appelé seul.
        $this->call(RoleSeeder::class);

        if (AcademicYear::query()->where('label', self::label(self::CURRENT_YEAR))->exists()) {
            throw new RuntimeException('Les données de démo sont déjà en base. Repartir de zéro : php artisan migrate:fresh --seed');
        }

        $this->faker = FakerFactory::create('fr_FR');
        $this->faker->seed(self::CURRENT_YEAR);
        $this->passwordHash = Hash::make('password');

        DB::transaction(function () {
            $previousYear = $this->createYear(self::PREVIOUS_YEAR, isCurrent: false);
            $currentYear = $this->createYear(self::CURRENT_YEAR, isCurrent: true);

            $previousClasses = $this->createClasses($previousYear);
            $currentClasses = $this->createClasses($currentYear);

            foreach (self::LEVELS as $rank => $level) {
                for ($i = 0; $i < self::STUDENTS_PER_CLASS; $i++) {
                    $student = $this->createStudent($rank);
                    $this->enroll($student, $currentYear, $currentClasses[$level]);

                    // Sauf en 6e, l'élève était déjà là l'an dernier, un niveau plus bas.
                    if ($rank > 0) {
                        $this->enroll($student, $previousYear, $previousClasses[self::LEVELS[$rank - 1]]);
                    }
                }
            }

            $this->attachFamilies();
        });
    }

    public static function label(int $startYear): string
    {
        return $startYear.'-'.($startYear + 1);
    }

    private function createYear(int $startYear, bool $isCurrent): AcademicYear
    {
        return AcademicYear::factory()->create([
            'label' => self::label($startYear),
            'start_date' => CarbonImmutable::create($startYear, 9, 1)->toDateString(),
            'end_date' => CarbonImmutable::create($startYear + 1, 6, 30)->toDateString(),
            'is_current' => $isCurrent,
        ]);
    }

    /**
     * @return array<string, SchoolClass> les classes de l'année, par niveau
     */
    private function createClasses(AcademicYear $year): array
    {
        $classes = [];
        foreach (self::LEVELS as $level) {
            $classes[$level] = SchoolClass::factory()->for($year)->create([
                'name' => $level.' A',
                'level' => $level,
                'capacity' => self::CLASS_CAPACITY,
            ]);
        }

        return $classes;
    }

    private function createStudent(int $levelRank): Student
    {
        $gender = $this->faker->randomElement(['M', 'F']);
        $age = self::AGE_IN_SIXTH + $levelRank;
        $birthYear = self::CURRENT_YEAR - $age - $this->faker->numberBetween(0, 1); // les élèves nés en fin d'année ont un an de moins à la rentrée

        return Student::factory()->create([
            'matricule' => sprintf('MAT-%05d', $this->nextMatricule++),
            'first_name' => $this->faker->randomElement($gender === 'M' ? self::BOY_NAMES : self::GIRL_NAMES),
            'last_name' => $this->faker->randomElement(self::LAST_NAMES),
            'birth_date' => CarbonImmutable::create($birthYear, $this->faker->numberBetween(1, 12), $this->faker->numberBetween(1, 28))->toDateString(),
            'gender' => $gender,
            'status' => 'active',
        ]);
    }

    private function enroll(Student $student, AcademicYear $year, SchoolClass $class): void
    {
        Enrollment::factory()->create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'class_id' => $class->id,
            'status' => 'confirmed',
            'discount_amount' => 0,
            'enrolled_at' => CarbonImmutable::create($year->start_date->year, 9, $this->faker->numberBetween(1, 20), 9),
        ]);
    }

    /**
     * Regroupe les élèves par famille : les frères et sœurs portent le même nom et partagent leurs parents.
     * Chaque élève a exactement un parent payeur, celui qui règle les frais par Mobile Money.
     */
    private function attachFamilies(): void
    {
        $students = collect($this->faker->shuffle(Student::query()->orderBy('id')->get()->all()));

        while ($students->isNotEmpty()) {
            $children = $this->takeSiblings($students);
            $lastName = $children[0]->last_name;

            $guardians = $this->createGuardians($lastName);
            $payerIndex = $this->faker->numberBetween(0, count($guardians) - 1);

            foreach ($children as $child) {
                $child->update(['last_name' => $lastName]);

                foreach ($guardians as $index => [$guardian, $relationship]) {
                    $child->guardians()->attach($guardian->id, [
                        'relationship' => $relationship,
                        'is_payer' => $index === $payerIndex,
                    ]);
                }
            }
        }
    }

    /**
     * Retire de la liste un enfant unique (le plus souvent), ou deux à trois frères et sœurs.
     *
     * @param  Collection<int, Student>  $students
     * @return list<Student>
     */
    private function takeSiblings($students): array
    {
        $size = $this->faker->randomElement([1, 1, 1, 1, 2, 2, 3]);
        $children = [];
        for ($i = 0; $i < $size && $students->isNotEmpty(); $i++) {
            $children[] = $students->shift();
        }

        return $children;
    }

    /**
     * Les deux parents dans la plupart des familles, sinon la mère seule ou un tuteur.
     *
     * @return list<array{0: Guardian, 1: string}>
     */
    private function createGuardians(string $lastName): array
    {
        $situation = $this->faker->randomElement(['parents', 'parents', 'parents', 'mother', 'tutor']);

        return match ($situation) {
            'parents' => [
                [$this->createGuardian($this->faker->randomElement(self::BOY_NAMES), $lastName), 'father'],
                [$this->createGuardian($this->faker->randomElement(self::GIRL_NAMES), $lastName), 'mother'],
            ],
            'mother' => [
                [$this->createGuardian($this->faker->randomElement(self::GIRL_NAMES), $lastName), 'mother'],
            ],
            'tutor' => [
                [$this->createGuardian($this->faker->randomElement(self::BOY_NAMES), $this->faker->randomElement(self::LAST_NAMES)), 'tutor'],
            ],
        };
    }

    private function createGuardian(string $firstName, string $lastName): Guardian
    {
        // Un compte par parent de démo : il peut se connecter et payer comme un vrai parent.
        $phone = $this->newPhone();
        $user = User::factory()->create([
            'name' => $firstName.' '.mb_strtoupper($lastName),
            'email' => sprintf('parent%03d@parents.test', ++$this->accountNumber),
            'phone' => $phone,
            'password' => $this->passwordHash,
            'role' => Role::Guardian->value,
            'email_verified_at' => now(),
        ]);
        $user->assignRole(Role::Guardian->value);

        return Guardian::factory()->create([
            'user_id' => $user->id,
            'full_name' => $firstName.' '.mb_strtoupper($lastName),
            'phone_momo' => $phone,
            'email' => $this->faker->boolean(60) ? self::emailFor($firstName, $lastName) : null,
        ]);
    }

    // Numéro béninois à 10 chiffres (01 suivi de 8 chiffres), unique comme l'exige la table guardians.
    private function newPhone(): string
    {
        do {
            $phone = '+22901'.$this->faker->numerify('########');
        } while (isset($this->usedPhones[$phone]));

        $this->usedPhones[$phone] = true;

        return $phone;
    }

    private static function emailFor(string $firstName, string $lastName): string
    {
        return Str::slug($firstName).'.'.Str::slug($lastName).'@parents.test';
    }
}
