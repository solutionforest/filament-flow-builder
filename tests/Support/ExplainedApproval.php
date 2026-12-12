<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Tests\Support;

use SolutionForest\FilamentFlowBuilder\Data\Step;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinition;
use SolutionForest\FilamentFlowBuilder\Steps\ApprovalStep;
use SolutionForest\FilamentFlowBuilder\Steps\ExplainsDryRun;

/** An approval that says who it would ask in a test run. */
final class ExplainedApproval extends ApprovalStep implements ExplainsDryRun
{
    public function explain(Step $step, FlowDefinition $definition, array $context): array
    {
        return ['Asks: '.implode(', ', $this->chosenLabels($definition->approvers(), $step->settings['approvers'] ?? [])), 'Department: '.(is_string($context['department'] ?? null) ? $context['department'] : '—')];
    }
}
