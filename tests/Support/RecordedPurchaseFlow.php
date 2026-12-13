<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Tests\Support;

use SolutionForest\FilamentFlowBuilder\Data\Outcome;
use SolutionForest\FilamentFlowBuilder\Data\Step;
use SolutionForest\FilamentFlowBuilder\DryRun\DryRunRecord;

/** The purchase flow with "Load from…": two stored purchases, one still open and one finished. */
final class RecordedPurchaseFlow extends PurchaseFlow
{
    /** @var list<string> what was loaded, in order (a host would audit here) */
    public static array $loaded = [];

    public static function key(): string
    {
        return 'recorded-purchase';
    }

    public function dryRunLoadLabel(): ?string
    {
        return 'Load a purchase';
    }

    public function dryRunSearch(string $search): array
    {
        return array_filter(['PO-1' => 'PO-1 · Laptops', 'PO-2 · Desks' => 'PO-2 · Desks'], static fn (string $label): bool => str_contains($label, $search));
    }

    public function dryRunLoad(string $key): ?DryRunRecord
    {
        self::$loaded[] = $key;

        return match ($key) {
            // Manager approved; the director has not decided yet.
            'PO-1' => new DryRunRecord('PO-1', 'PO-1 · Laptops', ['amount' => '20000'], ['manager' => 'approve'], ['Amount' => 'HKD 20,000']),
            'PO-2' => new DryRunRecord('PO-2', 'PO-2 · Desks', ['amount' => '500'], ['manager' => 'approve', 'it' => 'funded'], readOnly: true, note: 'This purchase has been ordered.'),
            default => null,
        };
    }

    public function effects(Step $step, ?Outcome $outcome, array $input): array
    {
        return $outcome === null ? ['waits for '.$step->name] : [$step->name.' → '.$outcome->key];
    }
}
