<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * US-03 : authentification par jeton Sanctum (connexion, déconnexion, utilisateur courant).
 */
class AuthController extends Controller
{
    /**
     * POST /auth/login : échange un e-mail et un mot de passe contre un jeton.
     *
     * La limite de 5 essais par minute est appliquée avant d'arriver ici
     * (middleware `throttle:login`, défini dans AppServiceProvider).
     */
    public function login(LoginRequest $request): JsonResponse
    {
        // E-mail insensible à la casse : sur mobile, la première lettre est souvent mise en majuscule.
        $user = User::query()
            ->whereRaw('lower(email) = ?', [Str::lower($request->validated('email'))])
            ->first();

        // Même réponse pour un e-mail inconnu et un mauvais mot de passe : on ne révèle pas quels comptes existent.
        if (! $user || ! Hash::check($request->validated('password'), $user->password)
            || ($user->guardian && DB::table('guardian_activation_tokens')->where('guardian_id', $user->guardian->id)->exists())) {
            throw ValidationException::withMessages([
                'email' => ['Adresse e-mail ou mot de passe incorrect.'],
            ]);
        }

        $token = $user->createToken($request->validated('device_name') ?? 'web');

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }

    /** POST /auth/logout : révoque le jeton utilisé pour cette requête (les autres appareils restent connectés). */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /** GET /auth/me : utilisateur connecté et son rôle. */
    public function me(Request $request): JsonResponse
    {
        return response()->json((new UserResource($request->user()))->resolve($request));
    }
}
