<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Services\Guardians\GuardianActivation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class GuardianActivationController extends Controller
{
    public function activate(Request $request): JsonResponse
    {
        $values = $request->validate(['token' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/D'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed']]);
        DB::transaction(function () use ($values): void {
            $hash = hash('sha256', $values['token']);
            $guardianId = DB::table('guardian_activation_tokens')->where('token_hash', $hash)->value('guardian_id');
            // All activation operations lock guardian before token, including resends.
            $guardian = $guardianId ? Guardian::query()->whereKey($guardianId)->lockForUpdate()->first() : null;
            $row = $guardian ? DB::table('guardian_activation_tokens')->where('guardian_id', $guardian->id)->where('token_hash', $hash)->lockForUpdate()->first() : null;
            if (! $row || now()->greaterThanOrEqualTo(Carbon::parse($row->expires_at))) {
                throw ValidationException::withMessages(['token' => 'Lien invalide ou expiré.']);
            }
            $user = $guardian->user;
            if (! $user) {
                throw ValidationException::withMessages(['token' => 'Lien invalide ou expiré.']);
            }
            $user->forceFill(['password' => $values['password'], 'email_verified_at' => now()])->save();
            $user->tokens()->delete();
            DB::table('guardian_activation_tokens')->where('guardian_id', $guardian->id)->delete();
        });

        return response()->json(['message' => 'Compte activé.']);
    }

    public function resend(Guardian $guardian, GuardianActivation $activation): JsonResponse
    {
        $this->authorize('update', $guardian);
        $token = DB::transaction(function () use ($guardian, $activation): string {
            $locked = Guardian::query()->whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            if (! $locked->user_id || ! $locked->email || ! DB::table('guardian_activation_tokens')->where('guardian_id', $locked->id)->exists()) {
                throw new ConflictHttpException('Aucune activation en attente pour ce parent.');
            }

            return $activation->issue($locked);
        });

        return response()->json(['activation_delivery' => $activation->deliver($guardian, $token)]);
    }
}
