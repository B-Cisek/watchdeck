<?php

declare(strict_types=1);

namespace App\Alerting\Config;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class LogContainsConfig implements CountsOccurrences
{
    use RequiresWindowForOccurrences;

    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 500)]
        public string $text,
        public bool $caseSensitive = false,
        #[Assert\Range(min: 1, max: 10000)]
        public int $occurrences = 1,
        #[Assert\Range(min: 10, max: 86400)]
        public ?int $windowSeconds = null,
    ) {}
}
