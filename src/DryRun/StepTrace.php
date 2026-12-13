<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\DryRun;

/** What a test run did at one step. */
final readonly class StepTrace
{
    /** The item went through the step. */
    public const string PASSED = 'passed';

    /** The step's condition did not hold. */
    public const string SKIPPED = 'skipped';

    /** The chosen outcome ended the flow here, or sent the item back to the start. */
    public const string STOPPED = 'stopped';

    /** The item never got this far. */
    public const string NOT_REACHED = 'not_reached';

    /** The step has no outcome that moves on: the item would wait here. */
    public const string STUCK = 'stuck';

    /** A test run that pauses at decisions (FlowDefinition::play()) stopped here: the step needs a decision. */
    public const string WAITING = 'waiting';

    /**
     * @param  list<string>  $notes  what the step would do (ExplainsDryRun)
     * @param  string|null  $path  for a branch: the path it took ("yes" or "no")
     * @param  string|null  $outcomeKey  the key of the outcome taken
     * @param  string|null  $source  where the decision came from (a Decision constant)
     * @param  list<string>  $effects  what the step does to the item (FlowDefinition::effects())
     * @param  array<string, string>  $input  what the step reads, label => value (FlowDefinition::stepInput())
     */
    public function __construct(
        public string $state,
        public ?string $outcome = null,
        public ?string $why = null,
        public array $notes = [],
        public ?string $path = null,
        public ?string $outcomeKey = null,
        public ?string $source = null,
        public array $effects = [],
        public array $input = [],
    ) {}

    /** Whether a test run went to this step (passed, stopped, skipped, waited or got stuck there). */
    public function visited(): bool
    {
        return $this->state !== self::NOT_REACHED;
    }
}
