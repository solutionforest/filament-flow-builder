<?php

declare(strict_types=1);

use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use SolutionForest\FilamentFlowBuilder\Data\Flow;
use SolutionForest\FilamentFlowBuilder\Data\Step;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinitionRegistry;
use SolutionForest\FilamentFlowBuilder\DryRun\Decision;
use SolutionForest\FilamentFlowBuilder\DryRun\Simulation;
use SolutionForest\FilamentFlowBuilder\DryRun\StepTrace;
use SolutionForest\FilamentFlowBuilder\Livewire\FlowBuilder;
use SolutionForest\FilamentFlowBuilder\Tests\Support\PurchaseFlow;
use SolutionForest\FilamentFlowBuilder\Tests\Support\RecordedPurchaseFlow;

beforeEach(function (): void {
    app(FlowDefinitionRegistry::class)->register(RecordedPurchaseFlow::class);
    RecordedPurchaseFlow::$loaded = [];
});

/** @return array<string, mixed> manager → director (over 10,000) → IT budget */
function playerFlow(): array
{
    return ['steps' => [
        ['id' => 'manager', 'type' => 'approval', 'name' => 'Manager', 'settings' => ['approvers' => ['manager'], 'rule' => 'any']],
        ['id' => 'director', 'type' => 'approval', 'name' => 'Director', 'settings' => ['approvers' => ['director'], 'rule' => 'any'],
            'when' => ['type' => 'value', 'settings' => ['field' => 'amount', 'operator' => 'greater_than', 'value' => '10000']]],
        ['id' => 'it', 'type' => 'budget-check', 'name' => 'IT budget', 'settings' => ['budget_code' => 'IT-01']],
    ]];
}

function player(string $definition = 'purchase'): Testable
{
    return Livewire::test(FlowBuilder::class, ['definition' => $definition, 'flow' => playerFlow()])->call('startFlowTest');
}

it('plays with known decisions and pauses where one is missing', function (): void {
    $definition = new PurchaseFlow;
    $flow = Flow::fromArray(playerFlow());

    $paused = $definition->play($flow, ['amount' => '20000']);
    expect($paused->end)->toBe(Simulation::WAITING)
        ->and($paused->endStepId)->toBe('manager')
        ->and($paused->trace('manager')?->state)->toBe(StepTrace::WAITING)
        ->and($paused->trace('director')?->state)->toBe(StepTrace::NOT_REACHED)
        ->and($paused->visited())->toBe(['manager'])
        ->and($paused->outcome)->toBe('Waiting for a decision at Manager');

    $played = $definition->play($flow, ['amount' => '500'], ['manager' => new Decision('approve', Decision::RECORD), 'it' => new Decision('funded')]);
    expect($played->end)->toBe(Simulation::FINISHED)
        ->and($played->trace('manager')?->source)->toBe(Decision::RECORD)
        ->and($played->trace('manager')?->outcomeKey)->toBe('approve')
        ->and($played->trace('director')?->state)->toBe(StepTrace::SKIPPED)
        ->and($played->trace('director')?->input)->toBe(['Amount (HKD)' => '500'])
        ->and($played->trace('it')?->source)->toBe(Decision::TESTER)
        ->and($played->visited())->toBe(['manager', 'director', 'it']);

    // stepLabel() names steps in the run (for example translated seeded names).
    $labelled = new class extends PurchaseFlow
    {
        public function stepLabel(Step $step): string
        {
            return 'Step '.strtoupper($step->name);
        }
    };
    expect($labelled->play($flow, [])->outcome)->toBe('Waiting for a decision at Step MANAGER');

    // simulate() still never pauses: the first way forward, marked as the default.
    $simulated = $definition->simulate($flow, ['amount' => '500']);
    expect($simulated->end)->toBe(Simulation::FINISHED)
        ->and($simulated->trace('manager')?->source)->toBe(Decision::DEFAULT);
});

it('steps one card at a time, highlights the current card and pauses for a decision', function (): void {
    player()
        ->set('flowTestInput.amount', '20000')
        ->assertSee('Not started')
        ->assertSee('Press Next step or Run all to start.')
        ->call('flowTestNext')
        ->assertSet('flowTestCursor', 1)
        ->assertSeeHtml('data-current="true"')
        ->assertSeeHtml('data-testid="flow-test-decide"')
        // The folded phone sheet shows the prompt; it must not unfold over the paused card.
        ->assertDontSeeHtml('x-init="sheet = true"')
        ->assertSee('Waiting for a decision at Manager')
        ->assertSeeHtml('disabled="disabled" type="button" wire:loading.attr="aria-disabled" wire:loading.class="fi-disabled" wire:loading.class.delay.default="fi-loading" wire:target="flowTestNext"')
        // Next and Run all do nothing while the run waits.
        ->call('flowTestNext')->call('flowTestRunAll')
        ->assertSet('flowTestCursor', 1)
        ->call('flowTestDecide', 'manager', 'approve')
        ->assertSet('flowTestChoices', ['manager' => 'approve'])
        ->assertDontSeeHtml('data-testid="flow-test-decide"')
        ->assertSeeHtml('data-source="tester"')
        ->call('flowTestNext')
        ->assertSet('flowTestCursor', 2)
        ->call('flowTestDecide', 'director', 'approve')
        ->call('flowTestRunAll')
        ->call('flowTestDecide', 'it', 'funded')
        ->call('flowTestRunAll')
        ->assertSee('Order placed')
        ->assertSee('3 of 3 steps run');
});

it('ignores decisions for steps the run has not reached or outcomes a step does not have', function (): void {
    player()->set('flowTestInput.amount', '20000')
        ->call('flowTestDecide', 'manager', 'approve')
        ->assertSet('flowTestChoices', [])
        ->call('flowTestNext')
        ->call('flowTestDecide', 'manager', 'nope')
        ->call('flowTestDecide', 'director', 'approve')
        ->assertSet('flowTestChoices', []);
});

it('overrides a decision, marks it and runs the later steps again', function (): void {
    $test = player()->set('flowTestInput.amount', '20000')
        ->call('flowTestNext')->call('flowTestDecide', 'manager', 'approve')
        ->call('flowTestNext')->call('flowTestDecide', 'director', 'approve')
        ->call('flowTestNext')->call('flowTestDecide', 'it', 'funded')
        ->assertSee('Order placed');

    // Send it back at the manager: the director's and IT's decisions go, the run is replayed.
    $test->call('flowTestDecide', 'manager', 'changes')
        ->assertSet('flowTestChoices', ['manager' => 'changes'])
        ->assertSet('flowTestOverridden', ['manager'])
        ->assertSeeHtml('data-source="overridden"')
        ->assertSee('Back to');
    expect($test->instance()->flowSimulation()->trace('director')?->state)->toBe(StepTrace::NOT_REACHED);

    // Overriding back to approve runs the later steps again, up to the next decision.
    $test->call('flowTestDecide', 'manager', 'approve')
        ->assertSet('flowTestCursor', 2)
        ->assertSee('Waiting for a decision at Director');
});

it('resets the run but keeps the starting values', function (): void {
    player()->set('flowTestInput.amount', '20000')
        ->call('flowTestNext')->call('flowTestDecide', 'manager', 'approve')
        ->call('flowTestReset')
        ->assertSet('flowTestCursor', 0)
        ->assertSet('flowTestChoices', [])
        ->assertSet('flowTestOverridden', [])
        ->assertSet('flowTestInput.amount', '20000')
        ->assertDontSeeHtml('data-test-state=');
});

it('loads an item, replays its recorded decisions and pauses where there are none', function (): void {
    $test = player('recorded-purchase')
        ->assertSee('Load a purchase')
        ->set('flowTestSource.record', 'PO-1')
        ->assertSet('flowTestInput.amount', '20000')
        ->assertSet('flowTestRecorded', ['manager' => 'approve'])
        ->assertSee('PO-1 · Laptops')
        ->assertSee('HKD 20,000')
        ->call('flowTestRunAll')
        ->assertSeeHtml('data-source="record"')
        ->assertSee('From record')
        ->assertSee('Manager → approve')
        ->assertSee('waits for Director')
        ->assertSee('Waiting for a decision at Director');
    expect(RecordedPurchaseFlow::$loaded)->toBe(['PO-1']);

    // A recorded decision can be overridden on an open item.
    $test->call('flowTestDecide', 'manager', 'changes')
        ->assertSeeHtml('data-source="overridden"')
        ->assertSet('flowTestRecorded', ['manager' => 'approve']);

    // Back to sample values.
    $test->call('flowTestUnload')->assertSet('flowTestRecord', null)->assertSet('flowTestRecorded', []);
});

it('replays a finished item read-only', function (): void {
    player('recorded-purchase')
        ->set('flowTestSource.record', 'PO-2')
        ->assertSee('This purchase has been ordered.')
        ->call('flowTestRunAll')
        ->assertSee('Order placed')
        ->assertSee('Recorded decision: read-only.')
        ->assertDontSeeHtml('data-testid="flow-log-override-manager"')
        ->call('flowTestDecide', 'manager', 'changes')
        ->assertSet('flowTestChoices', []);
});

it('refuses an item the definition will not load', function (): void {
    player('recorded-purchase')
        ->set('flowTestSource.record', 'PO-9')
        ->assertSet('flowTestRecord', null)
        ->assertSet('flowTestSource', [])
        ->assertNotified('That item cannot be loaded.');
});

it('selects a card from the run log and works in the phone sheet', function (): void {
    player()->set('flowTestInput.amount', '500')
        ->call('flowTestNext')->call('flowTestDecide', 'manager', 'approve')
        ->call('flowTestNext')
        ->assertSeeHtml('data-testid="flow-log-director"')
        ->assertSee('Amount (HKD)')
        ->call('flowTestFocusStep', 'manager')
        ->assertSet('flowTestFocus', 'manager')
        ->assertDispatched('flow-test-focus', id: 'manager')
        ->assertSeeHtml('has-sheet')
        ->assertSeeHtml('data-testid="flow-sheet-toggle"')
        ->call('flowTestFocusStep', 'missing')
        ->assertSet('flowTestFocus', 'manager');
});
