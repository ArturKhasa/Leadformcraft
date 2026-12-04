<?php

namespace App\Support\Tariffs;

/**
 * Тариф из config/tariffs.php.
 */
final readonly class Plan
{
    public function __construct(
        public string $code,
        public string $name,
        public int $position,
        public ?int $maxForms,
        public ?int $maxLeads,
        public int $price,
    ) {}

    public function isFree(): bool
    {
        return $this->price === 0;
    }
}
