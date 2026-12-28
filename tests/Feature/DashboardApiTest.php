<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Feature;

use BadRush\Grapher\Tests\TestCase;
use Illuminate\Support\Facades\DB;

final class DashboardApiTest extends TestCase
{
    public function test_admin_can_create_update_duplicate_export_and_delete_dashboard(): void
    {
        $admin = $this->makeUser('Admin', ['admin']);

        $create = $this->actingAs($admin)->postJson('/grapher/api/dashboards', [
            'title' => 'Upstream & IIX',
            'layoutCols' => 3,
            'defaultTimeframe' => '3h',
            'refreshSeconds' => 60,
            'colorPalette' => 'eucalyptus-sand',
            'graphStyle' => 'in-fill-out-line',
            'curveMode' => 'linear',
            'lineWidth' => 'bold',
            'carouselEnabled' => false,
            'panels' => [
                [
                    'title' => 'Border-1 Indosat',
                    'type' => 'single',
                    'portIds' => [101],
                    'capacity' => ['source' => 'manual', 'bps' => 10_000_000_000],
                    'scaleName' => 'Clean',
                ],
            ],
        ]);

        $create->assertCreated()
            ->assertJsonPath('dashboard.slug', 'upstream-iix')
            ->assertJsonPath('dashboard.defaultTimeframe', '3h')
            ->assertJsonPath('dashboard.colorPalette', 'eucalyptus-sand')
            ->assertJsonPath('dashboard.graphStyle', 'in-fill-out-line')
            ->assertJsonPath('dashboard.curveMode', 'linear')
            ->assertJsonPath('dashboard.lineWidth', 'bold')
            ->assertJsonPath('dashboard.panels.0.capacity.inBps', 10_000_000_000)
            ->assertJsonPath('dashboard.panels.0.capacity.outBps', 10_000_000_000);

        $update = $this->actingAs($admin)->putJson('/grapher/api/dashboards/upstream-iix', [
            'title' => 'Upstream & IIX Core',
            'slug' => 'upstream-iix-core',
            'layoutCols' => 3,
            'defaultTimeframe' => '3h',
            'graphStyle' => 'mirrored',
            'curveMode' => 'smooth',
            'lineWidth' => 'thin',
            'panels' => [
                [
                    'title' => 'Total Upstream',
                    'type' => 'aggregate',
                    'portIds' => [101, 102],
                    'capacity' => ['source' => 'ifSpeed'],
                    'scaleName' => 'Clean',
                ],
            ],
        ]);

        $update->assertOk()
            ->assertJsonPath('dashboard.title', 'Upstream & IIX Core')
            ->assertJsonPath('dashboard.slug', 'upstream-iix-core')
            ->assertJsonPath('dashboard.panels.0.type', 'aggregate');

        $dup = $this->actingAs($admin)->postJson('/grapher/api/dashboards/upstream-iix-core/duplicate');
        $dup->assertCreated()
            ->assertJsonPath('dashboard.slug', 'upstream-iix-core-copy')
            ->assertJsonPath('dashboard.graphStyle', 'mirrored')
            ->assertJsonPath('dashboard.lineWidth', 'thin');

        $export = $this->actingAs($admin)->getJson('/grapher/api/dashboards/upstream-iix-core/export');
        $export->assertOk()->assertJsonPath('plugin', 'badrush/librenms-grapher');

        $this->actingAs($admin)->deleteJson('/grapher/api/dashboards/upstream-iix-core-copy')
            ->assertOk()
            ->assertJsonPath('deleted', true);

        // Creating with placeholder 'new-noc-display' slug falls back to Dashboard Title
        $fromTitle = $this->actingAs($admin)->postJson('/grapher/api/dashboards', [
            'title' => 'Metro Jabalink',
            'slug' => 'new-noc-display',
            'layoutCols' => 2,
            'defaultTimeframe' => '3h',
            'panels' => [
                ['title' => 'Link A', 'type' => 'single', 'portIds' => [103]],
            ],
        ]);
        $fromTitle->assertCreated()->assertJsonPath('dashboard.slug', 'metro-jabalink');
    }

    public function test_non_editor_cannot_create_dashboard(): void
    {
        $viewer = $this->makeUser('Viewer', ['user']);

        $this->actingAs($viewer)->postJson('/grapher/api/dashboards', [
            'title' => 'Unauthorized',
            'panels' => [['title' => 'P1', 'type' => 'single', 'portIds' => [1]]],
        ])->assertForbidden();
    }

    public function test_lookup_ports_filters_by_hostname_ifname_and_ifalias(): void
    {
        $admin = $this->makeUser('Admin', ['admin']);

        $devId = DB::table('devices')->insertGetId([
            'hostname' => 'rtr-border1',
            'sysName' => 'rtr-border1',
            'status' => 1,
        ]);
        DB::table('ports')->insert([
            'device_id' => $devId,
            'ifName' => 'xe-0/0/0',
            'ifDescr' => 'xe-0/0/0',
            'ifAlias' => 'TRANSIT: Indosat Global',
            'ifSpeed' => 10_000_000_000,
            'ifOperStatus' => 'up',
        ]);

        $this->actingAs($admin)
            ->getJson('/grapher/api/lookup/ports?q=Indosat')
            ->assertOk()
            ->assertJsonCount(1, 'ports')
            ->assertJsonPath('ports.0.hostname', 'rtr-border1');
    }
}
