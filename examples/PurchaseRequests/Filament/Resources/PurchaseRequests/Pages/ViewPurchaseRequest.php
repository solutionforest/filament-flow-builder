<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\PurchaseRequests\Pages;

use Filament\Resources\Pages\ViewRecord;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\PurchaseRequests\PurchaseRequestResource;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\PurchaseRequests\WorkflowActions;

class ViewPurchaseRequest extends ViewRecord
{
    protected static string $resource = PurchaseRequestResource::class;

    protected function getHeaderActions(): array
    {
        return WorkflowActions::all();
    }
}
