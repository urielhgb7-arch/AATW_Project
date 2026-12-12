<?php

namespace Tests\Feature\Phase2;

use App\Models\AcademicYear;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\SchoolClass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\UsesReferenceTestDatabase;
use Tests\TestCase;

/**
 * US-22 : chaque réponse de la phase 2 respecte docs/openapi.yaml.
 * Critères : une liste porte « data » et « meta » conformes à PageMeta ; chaque élément porte
 * tous les champs « required » de son schéma, aucune clé hors « properties », et les types
 * simples sont ceux du contrat (null seulement si le schéma l'autorise).
 */
class ContractConformanceTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }
    use UsesReferenceTestDatabase;

    private const SCHEMA_PREFIX = '#/components/schemas/';

    /** @var array<string, mixed>|null */
    private static ?array $contract = null;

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

    public function test_list_endpoints_match_the_contract(): void
    {
        [$year, $class, $type, $schedule, $plan] = $this->seedReferences();

        foreach ([
            'academic-years' => 'AcademicYear',
            'classes' => 'SchoolClass',
            'fee-types' => 'FeeType',
            'fee-schedules' => 'FeeSchedule',
            'installment-plans' => 'InstallmentPlan',
        ] as $uri => $schema) {
            $response = $this->api('GET', $uri)->assertOk();
            $body = $response->json();

            $this->assertIsArray($body, $uri);
            $this->assertArrayHasKey('data', $body, $uri);
            $this->assertArrayHasKey('meta', $body, $uri);
            $this->assertTrue(array_is_list($body['data']), $uri.' : data doit être une liste JSON');
            $this->assertNotEmpty($body['data'], $uri.' : la liste ne devrait pas être vide');
            $this->assertPageMeta($body['meta'], $uri.'.meta');

            foreach ($body['data'] as $index => $item) {
                $this->assertIsArray($item, $uri.'.data.'.$index);
                $this->assertConforms($item, $schema, $uri.'.data.'.$index);
            }
        }
    }

    public function test_detail_endpoints_match_the_contract(): void
    {
        [$year, $class] = $this->seedReferences();

        foreach ([
            'academic-years/'.$year->id => 'AcademicYear',
            'classes/'.$class->id => 'SchoolClass',
        ] as $uri => $schema) {
            $body = $this->api('GET', $uri)->assertOk()->json();

            $this->assertIsArray($body, $uri);
            $this->assertConforms($body, $schema, $uri);
            $this->assertArrayHasKey('id', $body, $uri);
        }
    }

    /**
     * Un jeu de références complet, comme le fait l'écran de paramétrage.
     *
     * @return array{0: AcademicYear, 1: SchoolClass, 2: FeeType, 3: FeeSchedule, 4: InstallmentPlan}
     */
    private function seedReferences(): array
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id, 'capacity' => 40]);
        $type = FeeType::factory()->create();
        $schedule = FeeSchedule::factory()->create([
            'fee_type_id' => $type->id,
            'academic_year_id' => $year->id,
            'level' => $class->level,
        ]);
        $plan = InstallmentPlan::factory()->create([
            'academic_year_id' => $year->id,
            'level' => $class->level,
            'percentage' => '100.00',
        ]);

        return [$year, $class, $type, $schedule, $plan];
    }

    private function api(string $method, string $uri, array $data = [])
    {
        // Les gardes gardent l'utilisateur en mémoire entre deux requêtes simulées.
        Auth::forgetGuards();

        return $this->json($method, '/api/v1/'.$uri, $data, ['Authorization' => 'Bearer '.$this->adminToken]);
    }

    /**
     * Vérifie un objet contre un schéma nommé du contrat.
     *
     * @param  array<string, mixed>  $payload
     */
    private function assertConforms(array $payload, string $schema, string $path): void
    {
        $definition = $this->schema($schema);

        foreach ($definition['required'] as $field) {
            $this->assertArrayHasKey($field, $payload, $path.' : champ requis absent du contrat pour '.$field);
        }

        $unexpected = array_values(array_diff(array_keys($payload), array_keys($definition['properties'])));
        $this->assertSame([], $unexpected, $path.' : clés hors contrat '.implode(', ', $unexpected));

        foreach ($payload as $field => $value) {
            $this->assertValueMatches($value, $definition['properties'][$field], $path.'.'.$field);
        }
    }

    /** PageMeta : les quatre entiers du contrat, présents et typés. */
    private function assertPageMeta(mixed $meta, string $path): void
    {
        $this->assertIsArray($meta, $path);
        $properties = $this->schema('PageMeta')['properties'];

        foreach ($properties as $field => $node) {
            $this->assertArrayHasKey($field, $meta, $path.' : '.$field.' absent');
            $this->assertValueMatches($meta[$field], $node, $path.'.'.$field);
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function assertValueMatches(mixed $value, array $node, string $path): void
    {
        if (isset($node['$ref'])) {
            $schema = substr($node['$ref'], strlen(self::SCHEMA_PREFIX));
            if (is_array($value) && $this->schema($schema)['properties'] !== []) {
                $this->assertConforms($value, $schema, $path);

                return;
            }
            $this->assertValueMatches($value, $this->schema($schema), $path);

            return;
        }

        if (isset($node['allOf'])) {
            foreach ($node['allOf'] as $part) {
                $this->assertValueMatches($value, $part, $path);
            }

            return;
        }

        if (isset($node['enum'])) {
            $this->assertContains($value, $node['enum'], $path.' : valeur hors énumération');
        }

        if (! isset($node['type'])) {
            return;
        }

        $types = (array) $node['type'];
        $matches = false;
        foreach ($types as $type) {
            $matches = $matches || match ($type) {
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'string' => is_string($value),
                'boolean' => is_bool($value),
                'array', 'object' => is_array($value),
                'null' => $value === null,
                default => false,
            };
        }

        $this->assertTrue(
            $matches,
            sprintf('%s : type attendu %s, obtenu %s', $path, implode('|', $types), get_debug_type($value)),
        );

        if (isset($node['format']) && $node['format'] === 'date' && is_string($value)) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/D', $value, $path.' : date AAAA-MM-JJ attendue');
        }
    }

    /**
     * Résout $ref et allOf : propriétés et champs requis d'un schéma nommé.
     *
     * @return array{properties: array<string, mixed>, required: list<string>}
     */
    private function schema(string $name): array
    {
        $node = $this->contract()['components']['schemas'][$name] ?? null;
        $this->assertIsArray($node, 'Schéma absent du contrat : '.$name);

        return $this->flatten($node);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array{properties: array<string, mixed>, required: list<string>}
     */
    private function flatten(array $node): array
    {
        if (isset($node['$ref'])) {
            $name = $node['$ref'];
            $this->assertStringStartsWith(self::SCHEMA_PREFIX, $name, 'Référence hors components/schemas');

            return $this->schema(substr($name, strlen(self::SCHEMA_PREFIX)));
        }

        $properties = $node['properties'] ?? [];
        $required = $node['required'] ?? [];

        foreach ($node['allOf'] ?? [] as $part) {
            $resolved = $this->flatten($part);
            $properties += $resolved['properties'];
            $required = array_merge($required, $resolved['required']);
        }

        return ['properties' => $properties, 'required' => array_values(array_unique($required))];
    }

    /**
     * @return array<string, mixed>
     */
    private function contract(): array
    {
        return self::$contract ??= Yaml::parseFile(base_path('../docs/openapi.yaml'));
    }
}
