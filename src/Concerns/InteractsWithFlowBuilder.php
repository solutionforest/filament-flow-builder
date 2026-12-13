<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Concerns;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\MessageBag;
use SolutionForest\FilamentFlowBuilder\Actions\DryRunAction;
use SolutionForest\FilamentFlowBuilder\Canvas\CanvasBuilder;
use SolutionForest\FilamentFlowBuilder\Data\Arr;
use SolutionForest\FilamentFlowBuilder\Data\Flow;
use SolutionForest\FilamentFlowBuilder\Data\Step;
use SolutionForest\FilamentFlowBuilder\Data\StepPreset;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinition;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinitionRegistry;
use SolutionForest\FilamentFlowBuilder\DryRun\Decision;
use SolutionForest\FilamentFlowBuilder\DryRun\Simulation;
use SolutionForest\FilamentFlowBuilder\DryRun\StepTrace;
use SolutionForest\FilamentFlowBuilder\Steps\BranchStep;
use SolutionForest\FilamentFlowBuilder\Validation\FlowValidator;

/**
 * The flow builder on any Livewire component that has Filament schemas and
 * actions: the stand-alone FlowBuilder component uses it, and so can a page
 * that needs the canvas next to its own save, settings and checks.
 *
 * The host declares `public array $flow` (the flow as plain data) and says
 * which definition it edits, whether it is read-only and whether to show the
 * built-in "Test it as…" dry run. The Livewire members the trait adds all start
 * with "flow" (or end in "Flow…"), so they do not clash with the host's own. It renders the canvas with
 * `@include('flow-builder::canvas')` and the action
 * modals with `<x-filament-actions::modals />` (a Filament page already does).
 */
trait InteractsWithFlowBuilder
{
    /** "Only when" with no condition. */
    public const string FLOW_ALWAYS = '__always';

    /** The Start card's selection id. */
    public const string FLOW_START = CanvasBuilder::START;

    private const string PANEL_WHEN_TYPE = 'when_type';

    private const string PANEL_WHEN_SETTINGS = 'when_settings';

    private const string PANEL_REMINDER_DAYS = 'reminder_days';

    public ?string $flowSelected = null;

    /** @var array<string, mixed> the selected step, as the panel edits it */
    public array $flowStepData = [];

    /** @var array<string, mixed> the flow's own settings, as the Start panel edits them */
    public array $flowSettings = [];

    /** @var array<string, list<string>> step id (or "start") => problems the host found, e.g. on save */
    public array $flowProblems = [];

    /** Whether the canvas shows a test run instead of the settings panel. */
    public bool $flowTesting = false;

    /** @var array<string, mixed> the test input (the definition's dryRunSchema() fields) */
    public array $flowTestInput = [];

    /** @var array<string, mixed> step id => outcome key the tester picked */
    public array $flowTestChoices = [];

    /** @var array<string, mixed> step id => outcome key recorded for the loaded item (FlowDefinition::replay()) */
    public array $flowTestRecorded = [];

    /** @var list<string> steps whose earlier decision the tester changed */
    public array $flowTestOverridden = [];

    /** @var array{key: string, label: string, details: array<string, string>, read_only: bool, note: string|null}|null the loaded item */
    public ?array $flowTestRecord = null;

    /** @var array<string, mixed> the "Load from…" picker */
    public array $flowTestSource = [];

    /** How many of the run's steps the tester has stepped through. */
    public int $flowTestCursor = 0;

    /** The step whose log row the tester picked; its card is highlighted. */
    public ?string $flowTestFocus = null;

    /** Not Livewire state: only public properties are sent to the browser. */
    protected ?FlowDefinition $resolvedFlowDefinition = null;

    abstract public function flowDefinitionKey(): string;

    public function flowIsReadOnly(): bool
    {
        return false;
    }

    /**
     * Where the flow belongs (for example the record it is edited on). The definition reads it
     * with context(). The FlowBuilder component returns what FlowBuilderField::context() gave it.
     *
     * @return array<string, mixed>
     */
    public function flowContext(): array
    {
        return [];
    }

    public function flowHasDryRun(): bool
    {
        return true;
    }

    /** Called after every change to the flow (e.g. to mark the page unsaved). */
    protected function flowChanged(): void {}

    /** Called when "+" is used on a flow that already has the most steps it may. */
    protected function flowFull(int $max): void
    {
        Notification::make()->warning()->title(__('flow-builder::flow.too_many_steps', ['max' => $max]))->send();
    }

    /**
     * What the canvas view needs.
     *
     * @internal
     *
     * @return array{cards: list<array<string, mixed>>, start: array{selectable: bool, chips: list<string>, problems: list<string>}, flowDefinition: FlowDefinition, player: array<string, mixed>|null, log: list<array<string, mixed>>}
     */
    public function flowCanvas(): array
    {
        $player = $this->flowTesting ? $this->flowTestPlayer() : null;
        $canvas = $this->canvasBuilder($player);

        return [
            'cards' => $canvas->cards(),
            'start' => $canvas->start(),
            'flowDefinition' => $this->flowDefinition(),
            'player' => $player,
            'log' => $player === null ? [] : $this->flowTestLog($player),
        ];
    }

    public function selectFlowNode(?string $id): void
    {
        // Errors under the panel's fields belong to what was selected before.
        // Livewire's getErrorBag() is untyped; narrow to MessageBag so keys() is array<string>.
        $errorBag = $this->getErrorBag();
        $keys = $errorBag instanceof MessageBag ? $errorBag->keys() : [];
        $panelErrors = array_values(array_filter(
            $keys,
            static fn (string $key): bool => str_starts_with($key, 'flowStepData.') || str_starts_with($key, 'flowSettings.'),
        ));

        if ($panelErrors !== []) {
            $this->resetErrorBag($panelErrors);
        }

        // Choosing a card to change it ends a test run.
        $this->flowTesting = false;

        if ($id === self::FLOW_START) {
            $this->selectFlowStart();

            return;
        }

        $step = $id === null ? null : $this->currentFlow()->find($id);
        $this->flowSelected = $step?->id;
        $this->flowStepData = [];
        $this->forgetSchemas('flowStepForm');

        if ($step !== null) {
            $this->fillFlowPanel([
                'name' => $step->name,
                'settings' => $step->settings,
                self::PANEL_WHEN_TYPE => $step->when->type ?? ($step->isBranch() ? '' : self::FLOW_ALWAYS),
                self::PANEL_WHEN_SETTINGS => $step->when->settings ?? [],
                self::PANEL_REMINDER_DAYS => $step->reminderDays,
            ]);
        }
    }

    /**
     * Adds a step at a "+" of a lane (0 is the top of it; "" is the flow itself, "<branch id>:yes"
     * or ":no" a branch's path), from one of its type's presets.
     */
    public function insertFlowStep(int $position, string $type, string $preset = 'default', string $lane = Flow::ROOT): void
    {
        $definition = $this->flowDefinition();
        $stepType = $definition->stepType($type);
        $flow = $this->currentFlow();
        $chosen = $this->findPreset($stepType?->presets($definition) ?? [], $preset);

        if ($this->flowIsReadOnly() || $chosen === null || ! $flow->hasLane($lane)) {
            return;
        }

        if (count($flow->all()) >= $definition->maxSteps()) {
            $this->flowFull($definition->maxSteps());

            return;
        }

        $step = $stepType instanceof BranchStep
            ? BranchStep::make($definition->newStepId(), $chosen->name)->with(['when' => $chosen->when?->toArray()])
            : new Step($definition->newStepId(), $type, $chosen->name, $chosen->settings, $chosen->when, $chosen->reminderDays);
        $this->storeFlow($flow->insert($position, $step, $lane));
        $this->selectFlowNode($step->id);
    }

    /**
     * The preset with this key (the last one if a type repeats a key), or null.
     *
     * @param  list<StepPreset>  $presets
     */
    private function findPreset(array $presets, string $key): ?StepPreset
    {
        $found = null;

        foreach ($presets as $candidate) {
            $found = $candidate->key === $key ? $candidate : $found;
        }

        return $found;
    }

    public function removeFlowStep(string $id): void
    {
        if ($this->flowIsReadOnly()) {
            return;
        }

        $this->storeFlow($this->currentFlow()->remove($id));

        if ($this->flowSelected === $id) {
            $this->selectFlowNode($this->flowDefinition()->settingsSchema() === [] ? null : self::FLOW_START);
        }
    }

    /**
     * Drops a step on a "+": it then sits before the step now at $position of that "+"'s lane
     * (its own lane when none is given). A branch cannot be dropped into its own paths.
     */
    public function moveFlowStep(string $id, int $position, ?string $lane = null): void
    {
        if (! $this->flowIsReadOnly()) {
            $this->storeFlow($this->currentFlow()->move($id, $position, $lane));
        }
    }

    public function moveFlowStepUp(string $id): void
    {
        $index = $this->currentFlow()->indexOf($id);

        if ($index !== null && $index > 0) {
            $this->moveFlowStep($id, $index - 1);
        }
    }

    public function moveFlowStepDown(string $id): void
    {
        $index = $this->currentFlow()->indexOf($id);

        if ($index !== null) {
            // Moving to position p puts the step before the one now at p, so one place down is index + 2.
            $this->moveFlowStep($id, $index + 2);
        }
    }

    /** The panel edits the selected step; every change goes straight back into the flow. */
    public function updatedFlowStepData(mixed $value = null, ?string $key = null): void
    {
        if ($this->flowIsReadOnly()) {
            return;
        }

        // A different condition brings different fields: give each of them its key, starting from the condition's defaults.
        if ($key === self::PANEL_WHEN_TYPE) {
            $condition = is_string($value) ? $this->flowDefinition()->conditionType($value) : null;
            $this->fillFlowPanel([...$this->flowStepData, self::PANEL_WHEN_SETTINGS => $condition?->defaults($this->flowDefinition()) ?? []]);
        }

        $flow = $this->currentFlow();
        $step = $this->flowSelected === null ? null : $flow->find($this->flowSelected);

        if ($step !== null) {
            $this->storeFlow($flow->replace($step->with($this->panelChanges())));
        }
    }

    /**
     * The panel's state as the changes `Step::with()` takes.
     *
     * @return array<string, mixed>
     */
    private function panelChanges(): array
    {
        $whenType = is_string($this->flowStepData[self::PANEL_WHEN_TYPE] ?? null) ? $this->flowStepData[self::PANEL_WHEN_TYPE] : self::FLOW_ALWAYS;

        return [
            'name' => is_string($this->flowStepData['name'] ?? null) ? $this->flowStepData['name'] : '',
            'settings' => $this->flowStepData['settings'] ?? [],
            'when' => in_array($whenType, ['', self::FLOW_ALWAYS], true) ? null : ['type' => $whenType, 'settings' => $this->flowStepData[self::PANEL_WHEN_SETTINGS] ?? []],
            'reminder_days' => $this->flowStepData[self::PANEL_REMINDER_DAYS] ?? null,
        ];
    }

    /** The Start panel edits the flow's own settings. */
    public function updatedFlowSettings(): void
    {
        if (! $this->flowIsReadOnly()) {
            $this->storeFlow($this->currentFlow()->withSettings($this->flowSettings));
        }
    }

    public function flowSettingsForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('flowSettings')
            ->disabled($this->flowIsReadOnly())
            ->components($this->flowSelected === self::FLOW_START ? $this->flowDefinition()->settingsSchema() : []);
    }

    public function flowDryRunAction(): Action
    {
        return DryRunAction::make('flowDryRun')->definition($this->flowDefinitionKey())->flowUsing(fn (): Flow => $this->currentFlow());
    }

    public function flowStepForm(Schema $schema): Schema
    {
        $definition = $this->flowDefinition();
        $step = $this->flowSelected === null ? null : $this->currentFlow()->find($this->flowSelected);
        $type = $step === null ? null : $definition->stepType($step->type);

        if ($step === null || $type === null) {
            return $schema->statePath('flowStepData')->components([]);
        }

        $conditions = $definition->conditionTypes();
        $components = [
            TextInput::make('name')
                ->label(__('flow-builder::flow.panel.name'))
                ->maxLength(255)
                ->live(onBlur: true),
            Group::make($type->schema($definition))->statePath('settings'),
        ];

        if ($type->remindable()) {
            $components[] = TextInput::make(self::PANEL_REMINDER_DAYS)
                ->label(__('flow-builder::flow.panel.reminder'))
                ->helperText(__('flow-builder::flow.panel.reminder_help'))
                ->numeric()
                ->minValue(1)
                ->maxValue(365)
                ->suffix(__('flow-builder::flow.panel.days'))
                ->live(onBlur: true);
        }

        if ($conditions !== []) {
            // A branch's condition is its test ("If"), not an "only when": it has no "Always".
            $branch = $step->isBranch();
            $components[] = Select::make(self::PANEL_WHEN_TYPE)
                ->label($branch ? __('flow-builder::flow.branch.if') : __('flow-builder::flow.panel.when'))
                ->helperText($branch ? (string) __('flow-builder::flow.branch.if_help') : null)
                ->options([...($branch ? [] : [self::FLOW_ALWAYS => __('flow-builder::flow.panel.always')]), ...array_map(static fn ($c): string => $c->label(), $conditions)])
                ->placeholder($branch ? (string) __('flow-builder::flow.branch.choose') : null)
                ->selectablePlaceholder(false)
                ->native(false)
                ->live();

            foreach ($conditions as $key => $condition) {
                $components[] = Group::make($condition->schema($definition))
                    ->statePath(self::PANEL_WHEN_SETTINGS)
                    ->visible(fn (Get $get): bool => $get(self::PANEL_WHEN_TYPE) === $key);
            }
        }

        return $schema
            ->statePath('flowStepData')
            ->disabled($this->flowIsReadOnly())
            ->components($components);
    }

    /**
     * What the canvas draws, in running order.
     *
     * @internal the canvas view uses flowCanvas(); this stays for hosts that call it
     *
     * @return list<array<string, mixed>>
     */
    public function flowCards(): array
    {
        return $this->canvasBuilder($this->flowTesting ? $this->flowTestPlayer() : null)->cards();
    }

    /**
     * The Start card: the flow's own settings when the definition has any.
     *
     * @internal the canvas view uses flowCanvas(); this stays for hosts that call it
     *
     * @return array{selectable: bool, chips: list<string>, problems: list<string>}
     */
    public function flowStartCard(): array
    {
        return $this->canvasBuilder($this->flowTesting ? $this->flowTestPlayer() : null)->start();
    }

    /** @param array{shown: Simulation, current: string|null}|null $player */
    private function canvasBuilder(?array $player = null): CanvasBuilder
    {
        $flow = $this->currentFlow();
        $definition = $this->flowDefinition();

        return new CanvasBuilder(
            $flow,
            $definition,
            app(FlowValidator::class)->problems($flow, $definition),
            $this->flowProblems,
            $definition->warnings($flow),
            $player['shown'] ?? null,
            $player === null ? null : ($this->flowTestFocus ?? $player['current']),
        );
    }

    /** The registry builds a new object on every call, so the first one is kept for the request. */
    public function flowDefinition(): FlowDefinition
    {
        return $this->resolvedFlowDefinition ??= app(FlowDefinitionRegistry::class)->get($this->flowDefinitionKey())->withContext($this->flowContext());
    }

    /**
     * Fills the panel through its schema, so every field of the step type and
     * of the chosen condition has its key (the browser binds to each one).
     *
     * @param  array<string, mixed>  $state
     */
    private function fillFlowPanel(array $state): void
    {
        $this->forgetSchemas('flowStepForm');
        $this->getSchema('flowStepForm')?->fill($state);
    }

    /** The named schemas are rebuilt the next time they are asked for. */
    private function forgetSchemas(string ...$names): void
    {
        foreach ($names as $name) {
            unset($this->cachedSchemas[$name]);
        }
    }

    private function selectFlowStart(): void
    {
        if ($this->flowDefinition()->settingsSchema() === []) {
            return;
        }

        $this->flowSelected = self::FLOW_START;
        $this->flowStepData = [];
        $this->forgetSchemas('flowStepForm', 'flowSettingsForm');
        $this->getSchema('flowSettingsForm')?->fill($this->currentFlow()->settings);
    }

    /** Starts a test run on the canvas: the tester enters starting values, then steps through. */
    public function startFlowTest(): void
    {
        if (! $this->flowHasDryRun()) {
            return;
        }
        $this->flowTesting = true;
        $this->flowSelected = null;
        $this->flowTestCursor = 0;
        $this->flowTestFocus = null;
        $this->forgetSchemas('flowTestForm', 'flowTestSourceForm');
        $this->getSchema('flowTestForm')?->fill($this->flowTestInput);
        $this->getSchema('flowTestSourceForm')?->fill($this->flowTestSource);
    }

    public function stopFlowTest(): void
    {
        $this->flowTesting = false;
    }

    /** Runs the next step: its card lights up as running, then shows what happened. */
    public function flowTestNext(): void
    {
        $player = $this->flowTestPlayer();
        if ($player['waiting'] === null) {
            $this->flowTestCursor = min($player['revealed'] + 1, count($player['visited']));
        }
        $this->flowTestFocusOn($this->flowTestPlayer()['current']);
    }

    /** Runs on until the flow ends or a step needs a decision. */
    public function flowTestRunAll(): void
    {
        $this->flowTestCursor = count($this->flowTestPlayer()['visited']);
        $this->flowTestFocusOn($this->flowTestPlayer()['current']);
    }

    /** Back to the start: the tester's decisions go, the starting values and the loaded item stay. */
    public function flowTestReset(): void
    {
        $this->flowTestCursor = 0;
        $this->flowTestChoices = [];
        $this->flowTestOverridden = [];
        $this->flowTestFocus = null;
    }

    /**
     * Decides a step: where the run waits for one, or over an earlier decision (recorded or the
     * tester's). An override drops the tester's decisions after the step and runs the steps after
     * it again, up to the end or the next decision.
     */
    public function flowTestDecide(string $stepId, string $outcome): void
    {
        $definition = $this->flowDefinition();
        $step = $this->currentFlow()->find($stepId);
        $keys = [];
        foreach ($step === null ? [] : ($definition->stepType($step->type)?->outcomes($step, $definition) ?? []) as $candidate) {
            $keys[] = $candidate->key;
        }
        $player = $this->flowTestPlayer();
        $index = array_search($stepId, $player['visited'], true);
        if (! in_array($outcome, $keys, true) || $index === false || $index >= $player['revealed']) {
            return;
        }
        $trace = $player['simulation']->trace($stepId);
        if ($trace?->state === StepTrace::WAITING) {
            $this->flowTestChoices[$stepId] = $outcome;
            $this->flowTestFocusOn($stepId);

            return;
        }
        if ($trace?->outcomeKey === $outcome || ($trace?->source === Decision::RECORD && ($this->flowTestRecord['read_only'] ?? false))) {
            return;
        }

        $later = array_slice($player['visited'], $index + 1);
        $this->flowTestChoices = array_diff_key($this->flowTestChoices, array_flip($later));
        $this->flowTestChoices[$stepId] = $outcome;
        $this->flowTestOverridden = array_values(array_unique([...array_diff($this->flowTestOverridden, $later), $stepId]));
        // The steps after it run again, on to the end or the next decision.
        $this->flowTestCursor = count($this->flowTestPlayer()['visited']);
        $this->flowTestFocusOn($stepId);
    }

    /** A log row was picked: highlight its card. */
    public function flowTestFocusStep(string $stepId): void
    {
        if ($this->currentFlow()->find($stepId) !== null) {
            $this->flowTestFocusOn($stepId);
        }
    }

    private function flowTestFocusOn(?string $stepId): void
    {
        $this->flowTestFocus = $stepId;
        if ($stepId !== null) {
            $this->dispatch('flow-test-focus', id: $stepId);
        }
    }

    /** The "Load from…" picker changed: load that item, or go back to sample values. */
    public function updatedFlowTestSource(): void
    {
        $key = $this->flowTestSource['record'] ?? null;
        if (! is_scalar($key) || (string) $key === '') {
            $this->flowTestUnload();

            return;
        }
        $definition = $this->flowDefinition();
        $record = $definition->dryRunLoadLabel() === null ? null : $definition->dryRunLoad((string) $key);
        if ($record === null) {
            $this->flowTestSource = [];
            Notification::make()->danger()->title(__('flow-builder::flow.test.load_failed'))->send();

            return;
        }
        $this->flowTestRecord = $record->toSummary();
        $this->flowTestRecorded = $definition->replay($this->currentFlow(), $record);
        $this->flowTestInput = $record->input;
        $this->forgetSchemas('flowTestForm');
        $this->getSchema('flowTestForm')?->fill($this->flowTestInput);
        $this->flowTestReset();
    }

    /** Back to sample values: the loaded item and its recorded decisions go. */
    public function flowTestUnload(): void
    {
        $this->flowTestRecord = null;
        $this->flowTestRecorded = [];
        $this->flowTestSource = [];
        $this->forgetSchemas('flowTestForm', 'flowTestSourceForm');
        $this->flowTestReset();
    }

    /**
     * The decisions the run knows: the loaded item's, then the tester's on top.
     *
     * @return array<string, Decision>
     */
    public function flowTestDecisions(): array
    {
        $decisions = [];
        foreach ($this->flowTestRecorded as $step => $outcome) {
            if (is_string($outcome)) {
                $decisions[(string) $step] = new Decision($outcome, Decision::RECORD);
            }
        }
        foreach ($this->flowTestChoices as $step => $outcome) {
            if (is_string($outcome)) {
                $decisions[(string) $step] = new Decision($outcome, in_array((string) $step, $this->flowTestOverridden, true) ? Decision::OVERRIDDEN : Decision::TESTER);
            }
        }

        return $decisions;
    }

    /** The test run of the flow as it is on screen, with the starting values and the decisions so far. */
    public function flowSimulation(): Simulation
    {
        return $this->flowDefinition()->play($this->currentFlow(), Arr::stringKeyed($this->flowTestInput), $this->flowTestDecisions());
    }

    /**
     * Where the tester is in the run: the steps it goes to, how many have run, the current one,
     * whether it waits for a decision, and the run as the canvas shows it (only what has run).
     *
     * @return array{simulation: Simulation, shown: Simulation, visited: list<string>, revealed: int, current: string|null, waiting: string|null, done: bool}
     */
    public function flowTestPlayer(): array
    {
        $simulation = $this->flowSimulation();
        $visited = $simulation->visited();
        $revealed = max(0, min($this->flowTestCursor, count($visited)));
        $current = $visited[$revealed - 1] ?? null;
        $done = $revealed === count($visited) && $simulation->end !== Simulation::WAITING;
        $shown = [];
        foreach ($simulation->steps as $id => $trace) {
            $index = array_search((string) $id, $visited, true);
            if (($index !== false && $index < $revealed) || ($done && $index === false)) {
                $shown[(string) $id] = $trace;
            }
        }

        return [
            'simulation' => $simulation,
            'shown' => new Simulation($shown, $simulation->end, $simulation->outcome, $simulation->endStepId),
            'visited' => $visited,
            'revealed' => $revealed,
            'current' => $current,
            'waiting' => $current !== null && $simulation->trace($current)?->state === StepTrace::WAITING ? $current : null,
            'done' => $done,
        ];
    }

    /**
     * The run log: one row per step run so far, in order.
     *
     * @param  array{simulation: Simulation, visited: list<string>, revealed: int}  $player
     * @return list<array{id: string, number: int, name: string, state: string, outcome: string|null, source: string|null, why: string|null, input: array<string, string>, effects: list<string>, options: array<string, string>, locked: bool}>
     */
    public function flowTestLog(array $player): array
    {
        $definition = $this->flowDefinition();
        $flow = $this->currentFlow();
        $numbers = [];
        foreach ($flow->all() as $index => $step) {
            $numbers[$step->id] = $index + 1;
        }
        $readOnly = (bool) ($this->flowTestRecord['read_only'] ?? false);
        $rows = [];
        foreach (array_slice($player['visited'], 0, $player['revealed']) as $id) {
            $step = $flow->find($id);
            $trace = $player['simulation']->trace($id);
            if ($step === null || $trace === null) {
                continue;
            }
            $options = [];
            foreach ($step->isBranch() ? [] : ($definition->stepType($step->type)?->outcomes($step, $definition) ?? []) as $outcome) {
                $options[$outcome->key] = $outcome->label;
            }
            $rows[] = [
                'id' => $id,
                'number' => $numbers[$id] ?? 0,
                'name' => $definition->stepLabel($step),
                'state' => $trace->state,
                'outcome' => $trace->outcome,
                'outcome_key' => $trace->outcomeKey,
                'source' => $trace->source,
                'why' => $trace->why,
                'input' => $trace->input,
                'effects' => $trace->effects,
                // A decision can be changed where there was a choice, unless it is a read-only record.
                'options' => count($options) > 1 && in_array($trace->state, [StepTrace::PASSED, StepTrace::STOPPED], true) ? $options : [],
                'locked' => $readOnly && $trace->source === Decision::RECORD,
            ];
        }

        return $rows;
    }

    /** The starting values: the definition's test fields, live. Locked for a read-only item. */
    public function flowTestForm(Schema $schema): Schema
    {
        $components = [];
        foreach ($this->flowTesting ? $this->flowDefinition()->dryRunSchema() : [] as $component) {
            $components[] = $component instanceof Field ? $component->live(debounce: 400) : $component;
        }

        return $schema->statePath('flowTestInput')->disabled((bool) ($this->flowTestRecord['read_only'] ?? false))->components($components);
    }

    /** "Load from…": a real item's starting values and recorded decisions (FlowDefinition::dryRunLoad()). */
    public function flowTestSourceForm(Schema $schema): Schema
    {
        $definition = $this->flowDefinition();
        $label = $this->flowTesting ? $definition->dryRunLoadLabel() : null;

        return $schema->statePath('flowTestSource')->components($label === null ? [] : [
            Select::make('record')
                ->label($label)
                ->placeholder((string) __('flow-builder::flow.test.load_placeholder'))
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => $definition->dryRunSearch($search))
                ->getOptionLabelUsing(fn (mixed $value): string => $this->flowTestRecord['label'] ?? (is_scalar($value) ? (string) $value : ''))
                ->native(false)
                ->live(),
        ]);
    }

    /**
     * At steps with more than one way on, which one the test takes (default: the first forward).
     *
     * @deprecated 0.6.0 the test panel now pauses at decisions (flowTestDecide()); kept for hosts that render it
     */
    public function flowTestChoicesForm(Schema $schema): Schema
    {
        $definition = $this->flowDefinition();
        $components = [];
        foreach ($this->flowTesting ? $this->currentFlow()->steps : [] as $step) {
            $outcomes = $definition->stepType($step->type)?->outcomes($step, $definition) ?? [];
            if (count($outcomes) < 2) {
                continue;
            }
            $options = [];
            foreach ($outcomes as $outcome) {
                $options[$outcome->key] = $outcome->label;
            }
            $components[] = Select::make($step->id)
                ->label($step->name !== '' ? $step->name : (string) __('flow-builder::flow.unnamed'))
                ->options($options)
                ->placeholder((string) __('flow-builder::flow.test.first_forward'))
                ->native(false)
                ->live();
        }

        return $schema->statePath('flowTestChoices')->components($components);
    }

    protected function currentFlow(): Flow
    {
        return Flow::fromArray($this->flow);
    }

    private function storeFlow(Flow $flow): void
    {
        $this->flow = $flow->toArray();
        $this->flowChanged();
    }
}
