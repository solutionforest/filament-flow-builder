<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Filament\Resources\ApprovalFlows;

use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Models\ApprovalFlow;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\Workflow\PurchaseFlow;
use SolutionForest\FilamentFlowBuilder\Forms\FlowBuilderField;

/** Where administrators design approval flows. */
class ApprovalFlowResource extends Resource
{
    protected static ?string $model = ApprovalFlow::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationLabel = 'Approval flows';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->required(),
            FlowBuilderField::make('flow')->label('Approval flow')->definition(PurchaseFlow::class),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name'), TextColumn::make('updated_at')->since()])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApprovalFlows::route('/'),
            'create' => Pages\CreateApprovalFlow::route('/create'),
            'edit' => Pages\EditApprovalFlow::route('/{record}/edit'),
        ];
    }
}
