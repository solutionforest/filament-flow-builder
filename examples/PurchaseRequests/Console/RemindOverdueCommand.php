<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Console;

use Illuminate\Console\Command;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Workflow\PurchaseRequestWorkflow;

/** Schedule it: Schedule::command('purchase-requests:remind')->hourly(); */
class RemindOverdueCommand extends Command
{
    protected $signature = 'purchase-requests:remind';

    protected $description = 'Remind approvers of purchase requests waiting longer than their step\'s "Remind after" days';

    public function handle(PurchaseRequestWorkflow $workflow): int
    {
        $this->info($workflow->remindOverdue().' request(s) reminded.');

        return self::SUCCESS;
    }
}
