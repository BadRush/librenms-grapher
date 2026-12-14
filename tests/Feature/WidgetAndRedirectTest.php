<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Feature;

use BadRush\Grapher\Http\Controllers\GrapherListWidgetController;
use BadRush\Grapher\Tests\TestCase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

final class WidgetAndRedirectTest extends TestCase
{
    public function test_widget_route_is_discoverable_by_librenms_dashboard_controller(): void
    {
        $matched = null;
        foreach (Route::getRoutes() as $route) {
            if ($route instanceof LaravelRoute && $route->getPrefix() === 'ajax/dash' && str_ends_with($route->uri, 'grapher-list')) {
                $matched = $route;
                break;
            }
        }

        self::assertInstanceOf(LaravelRoute::class, $matched);
        $controller = $matched->getController();
        self::assertInstanceOf(GrapherListWidgetController::class, $controller);
        self::assertSame('Grapher Dashboards', $controller->getTitle());
    }

    public function test_dashboard_widget_renders_new_tab_links_grid_and_settings(): void
    {
        $admin = $this->makeUser('Admin', ['admin']);

        $this->actingAs($admin)->postJson('/grapher/api/dashboards', [
            'title' => 'Backbone Core',
            'slug' => 'backbone-core',
            'defaultTimeframe' => '3h',
            'carouselEnabled' => true,
            'carouselIntervalSeconds' => 30,
            'panels' => [
                ['title' => 'Core-1', 'type' => 'single', 'portIds' => [101]],
                ['title' => 'Core-2', 'type' => 'single', 'portIds' => [102]],
            ],
        ])->assertCreated();

        // Compact List mode (default)
        $listRes = $this->actingAs($admin)
            ->post('/ajax/dash/grapher-list', ['id' => 7])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('title', 'Grapher Dashboards')
            ->assertJsonPath('show_settings', 0);

        $listHtml = (string) $listRes->json('html');
        self::assertStringContainsString('Backbone Core', $listHtml);
        self::assertStringContainsString('/grapher/tv/backbone-core', $listHtml);
        self::assertStringContainsString('target="_blank"', $listHtml);
        self::assertStringContainsString('2 panels', $listHtml);

        // Tile Grid mode
        $gridRes = $this->actingAs($admin)
            ->post('/ajax/dash/grapher-list', ['id' => 7, 'layout' => 'grid'])
            ->assertOk()
            ->assertJsonPath('settings.layout', 'grid');
        self::assertStringContainsString('grid-template-columns', (string) $gridRes->json('html'));

        // Settings mode
        $settingsRes = $this->actingAs($admin)
            ->post('/ajax/dash/grapher-list', ['id' => 7, 'settings' => 1])
            ->assertOk()
            ->assertJsonPath('show_settings', 1);
        $settingsHtml = (string) $settingsRes->json('html');
        self::assertStringContainsString('dashboard-widget-settings', $settingsHtml);
        self::assertStringContainsString('Compact List', $settingsHtml);
        self::assertStringContainsString('Tile Grid', $settingsHtml);
    }

    public function test_single_dashboard_carousel_and_panel_filter_endpoint(): void
    {
        $admin = $this->makeUser('Admin', ['admin']);

        $created = $this->actingAs($admin)->postJson('/grapher/api/dashboards', [
            'title' => 'Backbone Only',
            'slug' => 'backbone-only',
            'carouselEnabled' => true,
            'carouselIntervalSeconds' => 30,
            'panels' => [
                ['title' => 'BB-1', 'type' => 'single', 'portIds' => [101]],
                ['title' => 'BB-2', 'type' => 'single', 'portIds' => [102]],
            ],
        ])->assertCreated();

        $panel2Id = (int) $created->json('dashboard.panels.1.id');

        // Single dashboard keeps carouselEnabled=true for internal page rotation
        $view = $this->actingAs($admin)->get('/grapher/tv/backbone-only')->assertOk();
        $view->assertSee('"carouselEnabled":true', false);

        // Single-panel telemetry query for Inspect Zoom Modal
        $this->actingAs($admin)
            ->getJson("/grapher/api/tv/backbone-only/data?range=30d&panel={$panel2Id}")
            ->assertOk()
            ->assertJsonPath('range', '30d')
            ->assertJsonCount(1, 'panels')
            ->assertJsonPath('panels.0.title', 'BB-2');
    }
}
