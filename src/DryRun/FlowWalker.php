<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\DryRun;

use SolutionForest\FilamentFlowBuilder\Data\Flow;
use SolutionForest\FilamentFlowBuilder\Data\Outcome;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinition;
use SolutionForest\FilamentFlowBuilder\Steps\BranchStep;
use SolutionForest\FilamentFlowBuilder\Steps\ExplainsDryRun;

/**
 * "Test it as…": walks the flow as it is on screen (saved or not) with the context the tester
 * entered, and says what happens at every step. At each step it takes the outcome the tester chose,
 * or the first one that moves forward; play() pauses where a decision is missing instead. Nothing is
 * dispatched or stored. A definition can replace it (FlowDefinition::simulate(), ::play()).
 */
final class FlowWalker
{
    /**
     * A test run that does not pause: at each step it takes the outcome the tester chose, or the
     * first one that moves forward.
     *
     * @param  array<string, mixed>  $context  the test input
     * @param  array<string, string>  $choices  step id => outcome key the tester picked
     */
    public function simulate(FlowDefinition $definition, Flow $flow, array $context, array $choices = []): Simulation
    {
        $decisions = [];
        foreach ($choices as $stepId => $outcome) {
            $decisions[(string) $stepId] = new Decision($outcome, Decision::TESTER);
        }

        return $this->play($definition, $flow, $context, $decisions, false);
    }

    /**
     * A test run with known decisions. Where a step offers more than one outcome and has no
     * decision, the run pauses there (WAITING) when $pause is on, or takes the first way forward.
     *
     * @param  array<string, mixed>  $context  the test input
     * @param  array<string, Decision>  $decisions  step id => decision (recorded, the tester's, …)
     */
    public function play(FlowDefinition $definition, Flow $flow, array $context, array $decisions = [], bool $pause = true): Simulation
    {
        $traces = [];
        $end = Simulation::FINISHED;
        $endStep = null;
        $stopped = false;

        $paths = [];

        foreach ($flow->sequence() as $placed) {
            $step = $placed->step;
            if ($stopped) {
                $traces[$step->id] = new StepTrace(StepTrace::NOT_REACHED);

                continue;
            }
            $off = $placed->offPath($paths);
            if ($off !== null) {
                $traces[$step->id] = new StepTrace(StepTrace::SKIPPED, why: self::otherPath($flow, $off));

                continue;
            }
            if ($step->isBranch()) {
                $paths[$step->id] = BranchStep::decide($step, $definition, $context);
                $traces[$step->id] = new StepTrace(
                    StepTrace::PASSED,
                    (string) __('flow-builder::flow.'.$paths[$step->id]),
                    BranchStep::sentence($step, $definition),
                    path: $paths[$step->id],
                    input: $definition->stepInput($step, $context),
                );

                continue;
            }
            $condition = $step->when === null ? null : $definition->conditionType($step->when->type);
            $settings = $step->when === null ? [] : $step->when->settings;
            if ($condition !== null && ! $condition->passes($settings, $context, $definition)) {
                $traces[$step->id] = new StepTrace(StepTrace::SKIPPED, why: $condition->describe($settings, $definition), input: $definition->stepInput($step, $context));

                continue;
            }

            $type = $definition->stepType($step->type);
            $notes = $type instanceof ExplainsDryRun ? $type->explain($step, $definition, $context) : ($type?->summary($step, $definition) ?? []);
            $outcomes = $type?->outcomes($step, $definition) ?? [];
            $input = $definition->stepInput($step, $context);
            [$chosen, $source] = self::choose($outcomes, $decisions[$step->id] ?? null, $pause);

            if ($chosen === null && $pause && count($outcomes) > 1) {
                $traces[$step->id] = new StepTrace(StepTrace::WAITING, notes: $notes, effects: $definition->effects($step, null, $context), input: $input);
                [$end, $endStep, $stopped] = [Simulation::WAITING, $step->id, true];

                continue;
            }
            if ($chosen === null) {
                $traces[$step->id] = new StepTrace(StepTrace::STUCK, notes: $notes, input: $input);
                [$end, $endStep, $stopped] = [Simulation::STUCK, $step->id, true];

                continue;
            }
            $state = $chosen->goesTo === Outcome::NEXT ? StepTrace::PASSED : StepTrace::STOPPED;
            $traces[$step->id] = new StepTrace($state, $chosen->label, notes: $notes, outcomeKey: $chosen->key, source: $source,
                effects: $definition->effects($step, $chosen, $context), input: $input);
            if ($state === StepTrace::STOPPED) {
                [$end, $endStep, $stopped] = [$chosen->goesTo === Outcome::START ? Simulation::RETURNED : Simulation::FINISHED, $step->id, true];
            }
        }

        $stepName = static function (?string $id) use ($flow, $definition): string {
            $step = $id === null ? null : $flow->find($id);

            return $step === null ? (string) __('flow-builder::flow.unnamed') : $definition->stepLabel($step);
        };
        $outcome = match ($end) {
            Simulation::STUCK => (string) __('flow-builder::flow.test.outcome_stuck', ['step' => $stepName($endStep)]),
            Simulation::WAITING => (string) __('flow-builder::flow.test.outcome_waiting', ['step' => $stepName($endStep)]),
            Simulation::RETURNED => (string) __('flow-builder::flow.test.outcome_returned', ['start' => $definition->returnLabel()]),
            default => (string) __('flow-builder::flow.test.outcome_finished', ['finish' => $definition->finishLabel()]),
        };

        return new Simulation($traces, $end, $outcome, $endStep);
    }

    /**
     * The outcome a step takes: its decision when the step offers it; else, when pausing, its only
     * outcome; else (not pausing) the first way forward, as test runs always did.
     *
     * @param  list<Outcome>  $outcomes
     * @return array{0: Outcome|null, 1: string|null}
     */
    private static function choose(array $outcomes, ?Decision $decision, bool $pause): array
    {
        foreach ($outcomes as $outcome) {
            if ($decision !== null && $decision->outcome === $outcome->key) {
                return [$outcome, $decision->source];
            }
        }
        if ($pause) {
            return count($outcomes) === 1 ? [$outcomes[0], Decision::DEFAULT] : [null, null];
        }
        foreach ($outcomes as $outcome) {
            if (in_array($outcome->goesTo, [Outcome::NEXT, Outcome::FINISH], true)) {
                return [$outcome, Decision::DEFAULT];
            }
        }

        return [null, null];
    }

    /**
     * Why a step is skipped: it sits on the path its branch did not take.
     *
     * @param  array{0: string, 1: string}  $guard
     */
    private static function otherPath(Flow $flow, array $guard): string
    {
        $branch = $flow->find($guard[0]);

        return (string) __('flow-builder::flow.branch.other_path', [
            'path' => __('flow-builder::flow.'.$guard[1]),
            'branch' => $branch === null || $branch->name === '' ? __('flow-builder::flow.unnamed') : $branch->name,
        ]);
    }

    /**
     * The test run as lines of text (the classic dialog).
     *
     * @param  array<string, mixed>  $context
     */
    public function walk(FlowDefinition $definition, Flow $flow, array $context): DryRunResult
    {
        $simulation = $this->simulate($definition, $flow, $context);
        $lines = [];
        foreach ($flow->all() as $step) {
            $trace = $simulation->trace($step->id);
            $name = $step->name !== '' ? $step->name : (string) __('flow-builder::flow.unnamed');
            $line = match ($trace?->state) {
                StepTrace::SKIPPED => (string) __('flow-builder::flow.test.skipped', ['step' => $name, 'why' => (string) $trace->why]),
                StepTrace::PASSED, StepTrace::STOPPED => (string) __('flow-builder::flow.test.passed', ['step' => $name, 'outcome' => (string) $trace->outcome]),
                StepTrace::STUCK => (string) __('flow-builder::flow.test.stuck_at', ['step' => $name]),
                default => null,
            };
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return new DryRunResult($lines, $simulation->outcome);
    }
}
