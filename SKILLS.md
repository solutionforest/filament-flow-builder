# Skills: filament-flow-builder

Recipes for AI coding agents working with this package. Read `README.md` for the full reference and `docs/guide.md` for the worked purchase-request example (`examples/PurchaseRequests`).

The package is a Filament v5 plugin (PHP ^8.3, Laravel 13, Livewire 4). It has no migrations, no config and no tables: a flow is plain JSON that the host app stores.

---

## skill: install

```bash
composer config repositories.flow-builder vcs https://github.com/solutionforest/filament-flow-builder
composer require "solutionforest/filament-flow-builder:^0.5.2"
php artisan filament:assets
```

Run `php artisan filament:assets` again after every package update.

---

## skill: add-a-flow-to-a-panel

1. Create a definition extending `Definitions\FlowDefinition`: `key()`, `stepTypeClasses()`, `approvers()`, `teams()`, `contextFields()`, plus optional `startLabel()` / `finishLabel()`.
2. Register it: `->plugin(FlowBuilderPlugin::make()->definitions([PurchaseFlow::class]))`.
3. Store the flow in a JSON column cast to `array`.
4. Put `FlowBuilderField::make('flow')->definition(PurchaseFlow::class)` in a Filament form (or use `Livewire\FlowBuilder` / `Concerns\InteractsWithFlowBuilder` on a page).

---

## skill: add-a-step-type

1. Extend `Steps\AbstractStepType`; implement `key()`, `label()`, `schema()`, `summary()`, `outcomes()`, `validate()`.
2. Each `Outcome` says where the item goes next: `Outcome::NEXT` or `Outcome::START` (send back).
3. Return problems from `validate()` as strings; they show on the card and block saving.
4. List the class in the definition's `stepTypeClasses()`.
5. Optional: `ExplainsDryRun` / `DescribesEffects` so "Test it as…" explains the step.

---

## skill: add-a-condition

1. Implement `Conditions\ConditionType`: `key()`, `label()`, `schema()`, `describe()`, `passes()`, `validate()`, `defaults()`.
2. List it in the definition's `conditionTypeClasses()`.
3. Values a condition can read come from `contextFields()`; the host supplies them when the flow runs.

---

## skill: run-a-flow

```php
$runner = app(FlowRunner::class);
$flow = Flow::fromArray($model->flow);
$position = $runner->start($definition, $flow, $context);
$position = $runner->decide($definition, $flow, Position::fromArray($stored), 'approve', $context);
```

- `FlowRunner` is stateless: persist `$position->toArray()` yourself and pass it back.
- `$position->state` is `Position::AT_STEP`, `RETURNED` or `FINISHED`.
- Do side effects (notify, tasks, audit) in listeners for `StepReached`, `StepSkipped`, `OutcomeChosen`, `FlowReturned`, `FlowFinished`. The runner does not count votes.

---

## skill: test-a-flow

- In the panel: **Test it as…** above the canvas (nothing is saved).
- In code: `$definition->play($flow, $input, [...decisions])` returns a `DryRun\Simulation`; `simulate()` takes the first way forward; `dryRun()` returns text.

---

## skill: quality-gate

Run before any PR:

```bash
composer format     # Pint
composer analyse    # PHPStan level 10
composer test       # Pest
```

One PR per change, Conventional Commits title. See `CONTRIBUTING.md`.
