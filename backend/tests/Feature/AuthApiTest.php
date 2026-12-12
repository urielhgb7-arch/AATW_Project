<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * US-03 : connexion, déconnexion et utilisateur courant (Sanctum).
 */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN_URL = '/api/v1/auth/login';

    private const LOGOUT_URL = '/api/v1/auth/logout';

    private const ME_URL = '/api/v1/auth/me';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // ── POST /auth/login ─────────────────────────────────────────────────

    public function test_la_connexion_renvoie_un_jeton_et_l_utilisateur_avec_son_role(): void
    {
        $admin = $this->userWithRole('admin');

        $this->postJson(self::LOGIN_URL, ['email' => $admin->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'phone', 'role', 'guardian_id']])
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonPath('user.guardian_id', null)
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $admin->id, 'name' => 'web']);
    }

    public function test_le_nom_de_l_appareil_est_enregistre_avec_le_jeton(): void
    {
        $user = $this->userWithRole('secretary');

        $this->loginAndGetToken($user, 'mobile');

        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $user->id, 'name' => 'mobile']);
    }

    public function test_la_connexion_d_un_parent_renvoie_son_guardian_id(): void
    {
        $user = $this->userWithRole('guardian');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);

        $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.role', 'guardian')
            ->assertJsonPath('user.guardian_id', $guardian->id);
    }

    public function test_l_e_mail_est_insensible_a_la_casse(): void
    {
        $user = $this->userWithRole('accountant');

        $this->postJson(self::LOGIN_URL, ['email' => strtoupper($user->email), 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_un_mauvais_mot_de_passe_renvoie_422_sans_jeton(): void
    {
        $user = $this->userWithRole('admin');

        $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'faux'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonMissingPath('token');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_un_e_mail_inconnu_recoit_la_meme_reponse_qu_un_mauvais_mot_de_passe(): void
    {
        $user = $this->userWithRole('admin');

        $mauvaisMotDePasse = $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'faux']);
        $emailInconnu = $this->postJson(self::LOGIN_URL, ['email' => 'inconnu@example.com', 'password' => 'faux']);

        $emailInconnu->assertUnprocessable();
        $this->assertSame($mauvaisMotDePasse->json(), $emailInconnu->json());
    }

    public function test_les_champs_obligatoires_sont_valides(): void
    {
        $this->postJson(self::LOGIN_URL, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_un_e_mail_qui_n_est_pas_du_texte_renvoie_422_et_non_une_erreur_serveur(): void
    {
        $this->postJson(self::LOGIN_URL, ['email' => ['a@example.com'], 'password' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    // ── Limite de 5 essais par minute ────────────────────────────────────

    public function test_le_sixieme_essai_est_bloque_meme_avec_le_bon_mot_de_passe(): void
    {
        $user = $this->userWithRole('admin');

        $this->echouerLaConnexion($user->email, 5);

        $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }

    public function test_la_connexion_est_de_nouveau_possible_apres_une_minute(): void
    {
        $user = $this->userWithRole('admin');
        $this->echouerLaConnexion($user->email, 5);

        $this->travel(61)->seconds();

        $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'password'])
            ->assertOk();
    }

    public function test_le_blocage_est_propre_a_chaque_adresse_e_mail(): void
    {
        $bloque = $this->userWithRole('admin');
        $autre = $this->userWithRole('secretary');

        $this->echouerLaConnexion($bloque->email, 5);

        $this->postJson(self::LOGIN_URL, ['email' => $autre->email, 'password' => 'password'])
            ->assertOk();
    }

    public function test_changer_la_casse_de_l_e_mail_ne_donne_pas_un_nouveau_compteur(): void
    {
        $user = $this->userWithRole('admin');

        foreach ([1, 2, 3, 4, 5] as $essai) {
            $email = $essai % 2 === 0 ? strtoupper($user->email) : $user->email;

            $this->postJson(self::LOGIN_URL, ['email' => $email, 'password' => 'faux'])
                ->assertUnprocessable();
        }

        $this->postJson(self::LOGIN_URL, ['email' => strtoupper($user->email), 'password' => 'password'])
            ->assertTooManyRequests();
    }

    // ── GET /auth/me ─────────────────────────────────────────────────────

    public function test_me_sans_jeton_renvoie_401(): void
    {
        $this->getJson(self::ME_URL)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Non authentifié.');
    }

    public function test_me_avec_un_jeton_invalide_renvoie_401(): void
    {
        $this->withToken('faux-jeton')->getJson(self::ME_URL)
            ->assertUnauthorized();
    }

    public function test_me_renvoie_l_utilisateur_du_jeton_obtenu_a_la_connexion(): void
    {
        $user = $this->userWithRole('secretary');
        $token = $this->loginAndGetToken($user);

        $this->withToken($token)->getJson(self::ME_URL)
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('role', 'secretary');
    }

    // ── POST /auth/logout ────────────────────────────────────────────────

    public function test_logout_sans_jeton_renvoie_401(): void
    {
        $this->postJson(self::LOGOUT_URL)->assertUnauthorized();
    }

    public function test_le_jeton_est_invalide_apres_la_deconnexion(): void
    {
        $user = $this->userWithRole('accountant');
        $token = $this->loginAndGetToken($user);

        $this->withToken($token)->postJson(self::LOGOUT_URL)->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Le garde garde l'utilisateur en mémoire entre deux requêtes d'un même test.
        Auth::forgetGuards();

        $this->withToken($token)->getJson(self::ME_URL)->assertUnauthorized();
    }

    public function test_la_deconnexion_ne_revoque_que_le_jeton_courant(): void
    {
        $user = $this->userWithRole('admin');
        $jetonWeb = $this->loginAndGetToken($user, 'web');
        $jetonMobile = $this->loginAndGetToken($user, 'mobile');

        $this->withToken($jetonWeb)->postJson(self::LOGOUT_URL)->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 1);

        Auth::forgetGuards();

        $this->withToken($jetonMobile)->getJson(self::ME_URL)->assertOk();
    }

    // ── Outils de test ───────────────────────────────────────────────────

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** Se connecte avec le mot de passe de la factory et renvoie le jeton. */
    private function loginAndGetToken(User $user, string $deviceName = 'web'): string
    {
        return $this->postJson(self::LOGIN_URL, [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => $deviceName,
        ])->assertOk()->json('token');
    }

    private function echouerLaConnexion(string $email, int $fois): void
    {
        for ($essai = 1; $essai <= $fois; $essai++) {
            $this->postJson(self::LOGIN_URL, ['email' => $email, 'password' => 'faux'])
                ->assertUnprocessable();
        }
    }
}
