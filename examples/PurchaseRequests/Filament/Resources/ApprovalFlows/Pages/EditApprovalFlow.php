<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\ApprovalFlows\Pages;

use Filament\Resources\Pages\EditRecord;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\ApprovalFlows\ApprovalFlowResource;

class EditApprovalFlow extends EditRecord
{
    protected static string $resource = ApprovalFlowResource::class;
}
