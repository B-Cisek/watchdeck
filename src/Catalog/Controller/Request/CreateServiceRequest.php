<?php

declare(strict_types=1);

namespace App\Catalog\Controller\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateServiceRequest
{
    public function __construct(
        public string $name,
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Uuid]
        public ?string $groupId = null,
    ) {}
}
