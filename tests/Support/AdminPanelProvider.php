<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Tests\Support;

use Filament\Panel;
use Filament\PanelProvider;
use SolutionForest\FilamentFlowBuilder\FlowBuilderPlugin;

/** The first panel of the multi-panel tests: the purchase flow. */
final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->default()->id('admin')->path('admin')
            ->pages([PurchaseFlowPage::class])
            ->plugin(FlowBuilderPlugin::make()->definitions([PurchaseFlow::class]));
    }
}
