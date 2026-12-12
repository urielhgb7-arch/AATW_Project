<?php

namespace App\Services\MobileMoney;

/**
 * @brief État normalisé d'une transaction Mobile Money retourné par l'opérateur ou le simulateur.
 */
final readonly class MomoTransactionStatus
{
    public const PENDING = 'PENDING';

    public const SUCCESSFUL = 'SUCCESSFUL';

    public const FAILED = 'FAILED';

    public function __construct(
        public string $referenceId,
        public string $status,
        public ?string $providerRef = null,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?string $reason = null,
    ) {}

    /**
     * @brief Indique si le paiement a été confirmé par l'opérateur.
     *
     * @return bool `true` si le statut vaut `SUCCESSFUL`.
     */
    public function isSuccessful(): bool
    {
        return $this->status === self::SUCCESSFUL;
    }

    /**
     * @brief Indique si la transaction a échoué définitivement.
     *
     * @return bool `true` si le statut vaut `FAILED`.
     */
    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }
}
