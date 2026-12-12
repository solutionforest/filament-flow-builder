<?php

declare(strict_types=1);

namespace SolutionForest\FilamentFlowBuilder\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use SolutionForest\FilamentFlowBuilder\Definitions\FlowDefinitionRegistry;
use SolutionForest\FilamentFlowBuilder\Examples\PurchaseRequests\PurchaseRequestsServiceProvider;
use SolutionForest\FilamentFlowBuilder\FlowBuilderServiceProvider;
use SolutionForest\FilamentFlowBuilder\Tests\Support\AdminPanelProvider;
use SolutionForest\FilamentFlowBuilder\Tests\Support\ContextFlow;
use SolutionForest\FilamentFlowBuilder\Tests\Support\PurchaseFlow;
use SolutionForest\FilamentFlowBuilder\Tests\Support\StaffPanelProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        app(FlowDefinitionRegistry::class)->register(PurchaseFlow::class);
        app(FlowDefinitionRegistry::class)->register(ContextFlow::class);
        app('view')->addNamespace('flow-builder-test', __DIR__.'/Support/views');
    }

    protected function getPackageProviders($app): array
    {
        return [
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            SchemasServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            TablesServiceProvider::class,
            NotificationsServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            LivewireServiceProvider::class,
            FlowBuilderServiceProvider::class,
            // Two panels on one app, for the multi-panel tests.
            AdminPanelProvider::class,
            StaffPanelProvider::class,
            // The worked example (examples/PurchaseRequests): its tests run migrations, the rest never touch the database.
            PurchaseRequestsServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    }
}
