<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Tests\Support;

use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinition;
use SolutionForest\FilamentFlowBuilder\Steps\ApprovalStep;

/** A second flow, owned by the "staff" panel in the multi-panel tests. */
final class LeaveFlow extends FlowDefinition
{
    public static function key(): string
    {
        return 'leave';
    }

    protected function stepTypeClasses(): array
    {
        return [ApprovalStep::class];
    }

    public function startLabel(): string
    {
        return 'Staff member asks for leave';
    }

    public function approvers(): array
    {
        return ['supervisor' => 'Supervisor'];
    }
}
