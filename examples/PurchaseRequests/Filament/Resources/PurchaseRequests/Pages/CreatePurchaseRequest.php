<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\PurchaseRequests\Pages;

use Filament\Resources\Pages\CreateRecord;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\PurchaseRequests\PurchaseRequestResource;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Models\PurchaseRequest;

class CreatePurchaseRequest extends CreateRecord
{
    protected static string $resource = PurchaseRequestResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'requester_id' => auth()->id(), 'status' => PurchaseRequest::DRAFT];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
