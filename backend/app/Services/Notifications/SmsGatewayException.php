<?php

namespace App\Services\Notifications;

use RuntimeException;

/**
 * Erreur d'envoi d'un SMS (story US-06).
 *
 * Levée quand le fournisseur est indisponible, refuse le message ou renvoie
 * une réponse inattendue. L'appelant peut alors marquer la notification en
 * échec et conserver le motif dans notification_logs.error.
 */
class SmsGatewayException extends RuntimeException {}
