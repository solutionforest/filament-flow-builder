<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Tests\Support;

use Filament\Forms\Components\Select;
use SolutionForest\FilamentFlowBuilder\Data\Flow;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinition;

/** A definition that reads its context, explains its steps and warns. */
final class ContextFlow extends FlowDefinition
{
    public static function key(): string
    {
        return 'context';
    }

    public function contextFields(): array
    {
        return ['department' => 'Department'.(isset($this->context()['form']) ? ' ('.$this->context()['form'].')' : '')];
    }

    public function approvers(): array
    {
        return ['manager' => 'Line manager', 'nobody' => 'Nobody yet'];
    }

    public function dryRunSchema(): array
    {
        return [Select::make('department')->options(['it' => 'IT', 'hr' => 'HR'])];
    }

    public function warnings(Flow $flow): array
    {
        $warnings = [];
        foreach ($flow->steps as $step) {
            if (in_array('nobody', is_array($step->settings['approvers'] ?? null) ? $step->settings['approvers'] : [], true)) {
                $warnings[$step->id] = ['Nobody can approve this step yet.'];
            }
        }

        return $warnings;
    }

    protected function stepTypeClasses(): array
    {
        return [ExplainedApproval::class];
    }
}
