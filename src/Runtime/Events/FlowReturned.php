<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Runtime\Events;

use SolutionForest\FilamentFlowBuilder\Data\Flow;
use SolutionForest\FilamentFlowBuilder\Data\Step;

/** The item went back to whoever started it (e.g. "Request changes"). */
final readonly class FlowReturned
{
    /** @param array<string, mixed> $context */
    public function __construct(
        public string $definition,
        public Flow $flow,
        public Step $from,
        public array $context,
    ) {}
}
