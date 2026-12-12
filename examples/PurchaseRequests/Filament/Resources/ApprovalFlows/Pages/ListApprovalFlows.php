<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\ApprovalFlows\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\ApprovalFlows\ApprovalFlowResource;

class ListApprovalFlows extends ListRecords
{
    protected static string $resource = ApprovalFlowResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
