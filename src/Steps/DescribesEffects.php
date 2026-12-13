<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Steps;

use SolutionForest\FilamentFlowBuilder\Data\Outcome;
use SolutionForest\FilamentFlowBuilder\Data\Step;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinition;

/**
 * A step type that can say, in a test run, what the step does to the item: "status: submitted →
 * under review", "needs 2 approvals". Shown in the run log. Optional; FlowDefinition::effects()
 * can answer for every type instead.
 */
interface DescribesEffects
{
    /**
     * @param  array<string, mixed>  $context  the test input
     * @param  Outcome|null  $outcome  the decision taken, or null while the step waits for one
     * @return list<string>
     */
    public function effects(Step $step, FlowDefinition $definition, array $context, ?Outcome $outcome): array;
}
