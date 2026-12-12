<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinitionRegistry;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Console\RemindOverdueCommand;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Workflow\ApproverDirectory;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Workflow\DatabaseApproverDirectory;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Workflow\PurchaseFlow;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Workflow\RecordHistory;

/** Wires the example into an app: tables, the definition, the user bridge, the audit log, the reminder command. */
class PurchaseRequestsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Swap this for your own users, roles or HR system.
        $this->app->singleton(ApproverDirectory::class, DatabaseApproverDirectory::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->app->make(FlowDefinitionRegistry::class)->register(PurchaseFlow::class);
        Event::subscribe(RecordHistory::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RemindOverdueCommand::class]);
        }
    }
}
