<?php

declare(strict_types=1);

namespace Workbench\App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use SolutionForest\FilamentFlowBuilder\Forms\FlowBuilderField;
use SolutionForest\FilamentFlowBuilder\Tests\Support\RecordedPurchaseFlow;

/** The workbench page: a purchase approval flow, saved to the session. */
final class EditPurchaseFlow extends Page
{
    protected static ?string $slug = 'purchase-flow';

    protected static ?string $title = 'Purchase approval';

    protected Width|string|null $maxContentWidth = Width::Full;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(): void
    {
        $this->form->fill(['flow' => session('purchase-flow', self::example())]);
    }

    /** @return array<string, mixed> manager → director (over 10,000) → IT budget, as in the README */
    private static function example(): array
    {
        return ['steps' => [
            ['id' => 'manager', 'type' => 'approval', 'name' => 'Line manager', 'settings' => ['approvers' => ['manager'], 'rule' => 'any']],
            ['id' => 'director', 'type' => 'approval', 'name' => 'Director', 'settings' => ['approvers' => ['director'], 'rule' => 'any'],
                'when' => ['type' => 'value', 'settings' => ['field' => 'amount', 'operator' => 'greater_than', 'value' => '10000']]],
            ['id' => 'it', 'type' => 'budget-check', 'name' => 'IT budget', 'settings' => ['budget_code' => 'IT-01']],
        ]];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            FlowBuilderField::make('flow')->hiddenLabel()->definition(RecordedPurchaseFlow::class),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [Action::make('save')->label('Save')->action(function (): void {
            session(['purchase-flow' => $this->form->getState()['flow']]);
            Notification::make()->success()->title('Saved')->send();
        })];
    }
}
