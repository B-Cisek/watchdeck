<?php

declare(strict_types=1);

namespace App\Alerting\Evaluator;

use App\Alerting\Exception\LogMatchFailed;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One per log trigger, tagged with its value: #[AsTaggedItem(TriggerType::X->value)]. It only
 * matches a line; the occurrences, the window and the cooldown are counted the same for all.
 */
#[AutoconfigureTag]
interface LogTriggerEvaluator
{
    /**
     * @param object $config the rule's config, of its trigger's config class
     *
     * @throws LogMatchFailed when the line cannot be matched, e.g. a regex runs out of backtracking
     */
    public function matches(object $config, string $message): bool;

    /** What the rule looks for, for the alert, e.g. „zawiera „ERROR”". */
    public function describe(object $config): string;
}
