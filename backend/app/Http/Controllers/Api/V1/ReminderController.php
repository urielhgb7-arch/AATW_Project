<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\SendDueReminders;
use Illuminate\Http\JsonResponse;

/**
 * @brief Déclenchement manuel des rappels d'échéance par l'administrateur (US-38).
 */
class ReminderController extends Controller
{
    /**
     * @brief Place l'envoi des rappels J-7 et J-2 en file d'attente (`POST /api/v1/notifications/reminders/run`).
     *
     * @return JsonResponse Confirmation HTTP `202 Accepted`.
     */
    public function run(): JsonResponse
    {
        SendDueReminders::dispatch();

        return response()->json([
            'message' => 'Rappels d’échéance mis en file d’attente.',
        ], 202);
    }
}
