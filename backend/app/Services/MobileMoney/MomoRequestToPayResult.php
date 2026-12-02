<?php

namespace App\Services\MobileMoney;

/**
 * @brief Résultat immédiat de l'appel « request to pay » auprès d'une passerelle MoMo.
 */
final readonly class MomoRequestToPayResult
{
    public function __construct(
        public bool $accepted,
        public string $status,
        public ?string $providerRef = null,
        public ?string $message = null,
    ) {}
}
