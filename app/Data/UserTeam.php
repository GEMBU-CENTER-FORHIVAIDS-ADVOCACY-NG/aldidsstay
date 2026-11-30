<?php

namespace App\Data;

readonly class UserTeam
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public bool $isPersonal,
        public ?string $role,
        public ?string $roleLabel,
        public ?bool $isCurrent = null,
        public ?string $status = null,
        public ?string $city = null,
        public ?string $country = null,
        public ?string $currency = null,
        public ?string $logoUrl = null,
    ) {
        //
    }
}
