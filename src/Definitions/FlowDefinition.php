<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Definitions;

use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SolutionForest\FilamentFlowBuilder\Conditions\ConditionType;
use SolutionForest\FilamentFlowBuilder\Conditions\ValueCondition;
use SolutionForest\FilamentFlowBuilder\Data\Flow;
use SolutionForest\FilamentFlowBuilder\Data\Outcome;
use SolutionForest\FilamentFlowBuilder\Data\Step;
use SolutionForest\FilamentFlowBuilder\DryRun\Decision;
use SolutionForest\FilamentFlowBuilder\DryRun\DryRunRecord;
use SolutionForest\FilamentFlowBuilder\DryRun\DryRunResult;
use SolutionForest\FilamentFlowBuilder\DryRun\FlowWalker;
use SolutionForest\FilamentFlowBuilder\DryRun\Simulation;
use SolutionForest\FilamentFlowBuilder\Steps\ApprovalStep;
use SolutionForest\FilamentFlowBuilder\Steps\DescribesEffects;
use SolutionForest\FilamentFlowBuilder\Steps\StepType;

/**
 * One kind of flow in your app ("Leave request", "Purchase approval"): which
 * step and condition types designers may use, what the start and finish
 * mean, and the choices the built-in types need. Extend it and register it
 * on the plugin.
 */
abstract class FlowDefinition
{
    /** @var array<string, mixed> */
    private array $context = [];

    /** @var array<string, StepType>|null */
    private ?array $stepTypes = null;

    /** @var array<string, ConditionType>|null */
    private ?array $conditionTypes = null;

    /** Stored with the builder; lowercase letters, digits, dashes. */
    abstract public static function key(): string;

    public function label(): string
    {
        return Str::headline(static::key());
    }

    /** @return list<class-string<StepType>> */
    protected function stepTypeClasses(): array
    {
        return [ApprovalStep::class];
    }

    /** @return list<class-string<ConditionType>> */
    protected function conditionTypeClasses(): array
    {
        return [ValueCondition::class];
    }

    /** The start card: who sets the flow going. */
    public function startLabel(): string
    {
        return (string) __('flow-builder::flow.start_name');
    }

    /** The finish card: what happens when every step is done. */
    public function finishLabel(): string
    {
        return (string) __('flow-builder::flow.finish_name');
    }

    /** @return array<string, string> approver id => name, for the built-in approval step */
    public function approvers(): array
    {
        return [];
    }

    /** @return array<string, string> context key => label, for the built-in value condition */
    public function contextFields(): array
    {
        return [];
    }

    /** @return array<string, string> team id => name, for the built-in parallel step */
    public function teams(): array
    {
        return [];
    }

    /**
     * The flow's own settings, edited when someone selects the Start card
     * (name, what it applies to, …). Stored in the flow under "settings".
     *
     * @return list<Component|Field>
     */
    public function settingsSchema(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return list<string> chips on the Start card
     */
    public function startSummary(array $settings): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return list<string> what is wrong with the flow's own settings
     */
    public function validateSettings(array $settings): array
    {
        return [];
    }

    /**
     * What "Test it as…" asks for: by default one field per context value.
     *
     * @return list<Component|Field>
     */
    public function dryRunSchema(): array
    {
        $fields = [];

        foreach ($this->contextFields() as $key => $label) {
            $fields[] = TextInput::make($key)->label($label)->live(onBlur: true);
        }

        return $fields;
    }

    /**
     * A test run with outcomes the tester chose (step id => outcome key); the canvas's test mode
     * uses it. Override it, or give step types ExplainsDryRun, to say more.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $choices
     */
    public function simulate(Flow $flow, array $input, array $choices = []): Simulation
    {
        return app(FlowWalker::class)->simulate($this, $flow, $input, $choices);
    }

    /**
     * The test run the canvas steps through: known decisions are used, and the run pauses at the
     * first step that offers more than one outcome and has none. Override it (with simulate())
     * when your flow does not run top to bottom.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, Decision>  $decisions  step id => decision
     */
    public function play(Flow $flow, array $input, array $decisions = []): Simulation
    {
        return app(FlowWalker::class)->play($this, $flow, $input, $decisions);
    }

    /**
     * What a step does to the item in a test run, as short lines for the run log ("status: draft →
     * review"). $outcome is null while the step waits for a decision. By default the step type
     * answers when it implements DescribesEffects.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function effects(Step $step, ?Outcome $outcome, array $input): array
    {
        $type = $this->stepType($step->type);

        return $type instanceof DescribesEffects ? $type->effects($step, $this, $input, $outcome) : [];
    }

    /** How the test run names a step (outcome, decision prompt, run log). Override to translate stored names. */
    public function stepLabel(Step $step): string
    {
        return $step->name !== '' ? $step->name : (string) __('flow-builder::flow.unnamed');
    }

    /**
     * What a step reads from the starting values, label => value, for the run log. By default the
     * context field its condition looks at (the built-in value condition's "field").
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function stepInput(Step $step, array $input): array
    {
        $field = $step->when?->settings['field'] ?? null;
        if (! is_string($field) || $field === '') {
            return [];
        }
        $value = $input[$field] ?? null;

        return [$this->contextFields()[$field] ?? $field => match (true) {
            is_bool($value) => (string) __($value ? 'flow-builder::flow.yes' : 'flow-builder::flow.no'),
            is_scalar($value) => (string) $value,
            default => '—',
        }];
    }

    /**
     * "Load from…" in the test panel: its label, or null for no loader. Pair it with
     * dryRunSearch() and dryRunLoad().
     */
    public function dryRunLoadLabel(): ?string
    {
        return null;
    }

    /**
     * Items the tester may load, key => label. Only offer what the signed-in user may see.
     *
     * @return array<array-key, string> numeric keys (record ids) are fine; they come back as strings
     */
    public function dryRunSearch(string $search): array
    {
        return [];
    }

    /**
     * Loads one item for a test run: its starting values and recorded decisions. Called once per
     * load, so it is the place to audit who tested with what. Return null when the user may not
     * see it.
     */
    public function dryRunLoad(string $key): ?DryRunRecord
    {
        return null;
    }

    /**
     * The decisions already taken for a loaded item, step id => outcome key: the run uses them
     * ("from record") and pauses only where there is none.
     *
     * @return array<string, string>
     */
    public function replay(Flow $flow, DryRunRecord $record): array
    {
        return $record->decisions;
    }

    /**
     * Things worth a second look that do not stop the flow from being saved, by step id (or
     * "start"): shown in amber on the cards. Problems that must stop saving belong in
     * StepType::validate() / validateSettings().
     *
     * @return array<string, list<string>>
     */
    public function warnings(Flow $flow): array
    {
        return [];
    }

    /**
     * What the host page told the canvas about where the flow belongs (FlowBuilderField::context(),
     * InteractsWithFlowBuilder::flowContext()), for example the record it is edited on. Use it in
     * contextFields(), dryRunSchema(), approvers() or warnings().
     *
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }

    /**
     * A copy of this definition that knows where the flow belongs.
     *
     * @param  array<string, mixed>  $context
     */
    public function withContext(array $context): static
    {
        $copy = clone $this;
        $copy->context = $context;

        return $copy;
    }

    /**
     * "Test it as…": what happens to an item with this input. Override it to
     * run your own engine; the default walks the flow on screen.
     *
     * @param  array<string, mixed>  $input
     */
    public function dryRun(Flow $flow, array $input): DryRunResult
    {
        return app(FlowWalker::class)->walk($this, $flow, $input);
    }

    public function maxSteps(): int
    {
        return 30;
    }

    /** The id a new step gets; override to match ids your app already stores. */
    public function newStepId(): string
    {
        return Step::newId();
    }

    /** The heading of the Start card's panel. */
    public function settingsLabel(): string
    {
        return __('flow-builder::flow.panel.flow_settings');
    }

    /** What a card says when an outcome sends the item back to the start. */
    public function returnLabel(): string
    {
        return __('flow-builder::flow.goes_start');
    }

    /** @return array<string, StepType> */
    public function stepTypes(): array
    {
        if ($this->stepTypes === null) {
            $types = [];

            foreach ($this->stepTypeClasses() as $class) {
                $type = app()->make($class);

                if (! $type instanceof StepType) {
                    throw new InvalidArgumentException("[{$class}] is not a step type.");
                }

                $types[$type::key()] = $type;
            }

            $this->stepTypes = $types;
        }

        return $this->stepTypes;
    }

    /** @return array<string, ConditionType> */
    public function conditionTypes(): array
    {
        if ($this->conditionTypes === null) {
            $types = [];

            foreach ($this->conditionTypeClasses() as $class) {
                $type = app()->make($class);

                if (! $type instanceof ConditionType) {
                    throw new InvalidArgumentException("[{$class}] is not a condition type.");
                }

                $types[$type::key()] = $type;
            }

            $this->conditionTypes = $types;
        }

        return $this->conditionTypes;
    }

    public function stepType(string $key): ?StepType
    {
        return $this->stepTypes()[$key] ?? null;
    }

    public function conditionType(string $key): ?ConditionType
    {
        return $this->conditionTypes()[$key] ?? null;
    }
}
