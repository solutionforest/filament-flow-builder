<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\DryRun;

/**
 * A real item loaded into a test run ("Load from…"): the starting values it gives, the decisions
 * already recorded for it and what the test panel may show about it. The host builds it in
 * FlowDefinition::dryRunLoad(); nothing in it is written back.
 */
final readonly class DryRunRecord
{
    /**
     * @param  string  $key  what dryRunSearch() offered
     * @param  string  $label  how the panel names it (no personal data)
     * @param  array<string, mixed>  $input  starting values, keyed like dryRunSchema()
     * @param  array<string, string>  $decisions  step id => outcome key already recorded
     * @param  array<string, string>  $details  label => value shown in the panel
     * @param  bool  $readOnly  recorded decisions cannot be overridden (e.g. a finished case)
     * @param  string|null  $note  shown under the label (e.g. "This case has reached a final result")
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $input = [],
        public array $decisions = [],
        public array $details = [],
        public bool $readOnly = false,
        public ?string $note = null,
    ) {}

    /** @return array{key: string, label: string, details: array<string, string>, read_only: bool, note: string|null} */
    public function toSummary(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'details' => $this->details, 'read_only' => $this->readOnly, 'note' => $this->note];
    }
}
