<?php

declare(strict_types=1);

namespace App\Alerting\Config;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Without a window the lines would add up forever, so a count above one needs one.
 *
 * @phpstan-require-implements CountsOccurrences
 */
trait RequiresWindowForOccurrences
{
    #[Assert\Callback]
    public function validateWindow(ExecutionContextInterface $context): void
    {
        if ($this->occurrences > 1 && $this->windowSeconds === null) {
            $context->buildViolation('A window is required when more than one occurrence is needed.')
                ->atPath('windowSeconds')
                ->addViolation()
            ;
        }
    }
}
