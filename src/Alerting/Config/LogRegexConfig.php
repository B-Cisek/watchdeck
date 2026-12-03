<?php

declare(strict_types=1);

namespace App\Alerting\Config;

use App\Alerting\Validator\ValidRegex;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class LogRegexConfig implements CountsOccurrences
{
    use RequiresWindowForOccurrences;

    public function __construct(
        /** A PCRE pattern with its delimiters and flags, e.g. "/error \d{3}/i". */
        #[Assert\NotBlank, Assert\Length(max: 500), ValidRegex]
        public string $pattern,
        #[Assert\Range(min: 1, max: 10000)]
        public int $occurrences = 1,
        #[Assert\Range(min: 10, max: 86400)]
        public ?int $windowSeconds = null,
    ) {}
}
