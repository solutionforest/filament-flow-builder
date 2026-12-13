<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\DryRun;

/** An outcome chosen at a step during a test run, and where the choice came from. */
final readonly class Decision
{
    /** Replayed from the loaded item's history (FlowDefinition::replay()). */
    public const string RECORD = 'record';

    /** Picked by the tester where the run paused. */
    public const string TESTER = 'tester';

    /** Picked by the tester over an earlier decision (recorded or their own); the steps after it run again. */
    public const string OVERRIDDEN = 'overridden';

    /** The step's only outcome, or the first way forward when the run does not pause. */
    public const string DEFAULT = 'default';

    public function __construct(
        public string $outcome,
        public string $source = self::TESTER,
    ) {}
}
