<?php

declare(strict_types=1);

namespace BadRush\Grapher;

use BadRush\Grapher\Console\SyncAssetsCommand;
use BadRush\Grapher\Data\LibreNmsPortRepository;
use BadRush\Grapher\Data\PortRepositoryInterface;
use BadRush\Grapher\Data\RrdSeriesFetcher;
use BadRush\Grapher\Data\SeriesAggregator;
use BadRush\Grapher\Document\DocumentValidator;
use BadRush\Grapher\Hooks\MenuEntry;
use BadRush\Grapher\Hooks\Settings;
use BadRush\Grapher\Hooks\SinglePage;
use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use BadRush\Grapher\Render\GdPngRenderer;
use BadRush\Grapher\Services\AssetStorageService;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

class GrapherServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/grapher.php', 'grapher');

        $this->app->singleton(PortRepositoryInterface::class, LibreNmsPortRepository::class);
        $this->app->singleton(GrapherDashboardPolicy::class);
        $this->app->singleton(DocumentValidator::class);
        $this->app->singleton(AssetStorageService::class);
        $this->app->singleton(GdPngRenderer::class);

        $this->app->singleton(RrdSeriesFetcher::class, static fn (): RrdSeriesFetcher => new RrdSeriesFetcher(
            rrdDir: LibreNmsBridge::rrdDir(),
            rrdtoolBin: LibreNmsBridge::rrdtoolBinary(),
            rrdcached: LibreNmsBridge::rrdcached(),
            timeoutSeconds: max(2, (int) config('grapher.rrd_timeout_seconds', 5)),
        ));

        $this->app->singleton(SeriesAggregator::class, function ($app): SeriesAggregator {
            /** @var PortRepositoryInterface $ports */
            $ports = $app->make(PortRepositoryInterface::class);
            /** @var RrdSeriesFetcher $fetcher */
            $fetcher = $app->make(RrdSeriesFetcher::class);

            return new SeriesAggregator(
                ports: $ports,
                rrdFetcher: $fetcher,
                stalenessSeconds: (int) config('grapher.staleness_seconds', 0),
                maxCustomDays: (int) config('grapher.max_custom_days', 31),
                rrdConcurrency: max(1, (int) config('grapher.rrd_concurrency', 4)),
            );
        });
    }

    public function boot(): void
    {
        $pluginName = LibreNmsBridge::PLUGIN_NAME;

        if ($this->app->bound(PluginManagerInterface::class)) {
            /** @var PluginManagerInterface $pluginManager */
            $pluginManager = $this->app->make(PluginManagerInterface::class);
            $pluginManager->publishHook($pluginName, MenuEntryHook::class, MenuEntry::class);
            $pluginManager->publishHook($pluginName, SinglePageHook::class, SinglePage::class);
            $pluginManager->publishHook($pluginName, SettingsHook::class, Settings::class);

            if (! $pluginManager->pluginEnabled($pluginName)) {
                return;
            }
        }

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'grapher');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'grapher');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        Gate::policy(GrapherDashboard::class, GrapherDashboardPolicy::class);

        // Never run permission DB writes during LibreNMS CLI/poller/discovery execution
        if ($this->app->runningInConsole()) {
            $this->commands([SyncAssetsCommand::class]);
        } else {
            LibreNmsBridge::ensureEditPermissionExists();
        }
    }
}
