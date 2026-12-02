<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes de l'API — préfixe /api/v1 (voir bootstrap/app.php)
|--------------------------------------------------------------------------
|
| Fichier UNIQUE pour toute l'équipe. Chaque US ajoute ses routes dans sa
| section ci-dessous, sans toucher aux sections des autres.
| Ne pas ajouter Route::prefix('v1') : le préfixe est déjà appliqué.
| Avant chaque PR : `php artisan route:list --path=api` pour vérifier
| qu'aucune route existante n'a disparu.
|
*/

// Socle : vérification que l'API répond (utilisé par la CI et le frontend).
Route::get('/ping', fn () => response()->json(['status' => 'ok']))->name('api.ping');

// --- US-03 Authentification (Elziana) ------------------------------------

Route::middleware('auth:sanctum')->group(function () {
    // --- US-04 Rôles et droits (Amos) ------------------------------------

    // TODO(US-12): Repointer cette route de test vers une vraie route /api/v1 protégée.
    Route::get('/role-access-check', fn () => response()->json(['status' => 'ok']))
        ->middleware('role:admin')
        ->name('api.role-access-check');

    // --- US-12 Référentiels (Stane) ---------------------------------------

    // --- US-13 Élèves et parents (Elziana) --------------------------------

    // --- US-14 / US-15 Inscriptions et relevés (Amos, Elziana) ------------

    // --- US-17 Paiement MoMo (Uriel) ---------------------------------------

    // --- US-25 / US-26 Espèces et remboursements (Amos, Elziana) ----------

    // --- US-29 / US-38 / US-39 Notifications (Gloria, Uriel) --------------

    // --- US-34 / US-35 / US-36 Statistiques et exports (Stane, Amos, Elziana)

    // --- US-27 Journal d'audit (Laurel) ----------------------------------
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->middleware('role:admin')
        ->name('api.audit-logs.index');
});

// --- US-18 Webhook Mobile Money (Gloria) — hors auth, vérifié par signature
