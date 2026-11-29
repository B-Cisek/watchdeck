<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RenameServiceGroup implements Command
{
    public function __construct(
        public Uuid $id,
        #[Assert\NotBlank(normalizer: 'trim'), Assert\Length(max: 100)]
        public string $name,
    ) {}
}
