<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Feature;

use BadRush\Grapher\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

final class TvEndpointTest extends TestCase
{
    public function test_tv_display_and_data_respect_session_and_revocable_token(): void
    {
        $admin = $this->makeUser('Admin', ['admin']);

        $devId = DB::table('devices')->insertGetId([
            'hostname' => 'rtr-border1',
            'sysName' => 'rtr-border1',
            'status' => 1,
        ]);
        $portId = DB::table('ports')->insertGetId([
            'device_id' => $devId,
            'ifName' => 'xe-0/0/0',
            'ifDescr' => 'xe-0/0/0',
            'ifAlias' => 'TRANSIT: Indosat',
            'ifSpeed' => 10_000_000_000,
            'ifOperStatus' => 'up',
        ]);

        mkdir($this->tempRrdDir.'/rtr-border1', 0750, true);
        $now = time();
        $aligned = (int) floor($now / 60) * 60;
        $rrdFile = $this->tempRrdDir."/rtr-border1/port-id{$portId}.rrd";
        (new Process([
            'rrdtool', 'create', $rrdFile,
            '--start', (string) ($aligned - 300),
            '--step', '60',
            'DS:INOCTETS:GAUGE:120:0:U',
            'DS:OUTOCTETS:GAUGE:120:0:U',
            'RRA:AVERAGE:0.5:1:20',
        ]))->mustRun();
        (new Process(['rrdtool', 'update', $rrdFile, ($aligned - 60).':200000000:50000000']))->mustRun();

        $this->actingAs($admin)->postJson('/grapher/api/dashboards', [
            'title' => 'NOC TV 1',
            'slug' => 'noc-tv-1',
            'panels' => [
                ['title' => 'Border-1', 'type' => 'single', 'portIds' => [$portId]],
            ],
        ])->assertCreated();

        // Clear authenticated session before testing unauthenticated TV access
        $this->app['auth']->guard()->logout();
        $this->flushSession();

        // Unauthenticated browser visit without token redirects to login with intended URL
        $this->get('/grapher/tv/noc-tv-1?range=6h')
            ->assertRedirect('/login')
            ->assertSessionHas('url.intended', url('/grapher/tv/noc-tv-1?range=6h'));

        // Explicit invalid token and JSON telemetry API remain 403
        $this->get('/grapher/tv/noc-tv-1?token=invalid')->assertForbidden();
        $this->getJson('/grapher/api/tv/noc-tv-1/data')->assertForbidden();

        // Rotate TV Display Token as admin
        $tokRes = $this->actingAs($admin)->postJson('/grapher/api/dashboards/noc-tv-1/token/rotate');
        $tokRes->assertOk()->assertJsonPath('tvTokenEnabled', true);
        $token = (string) $tokRes->json('token');

        // Clear session again to verify token-only TV access
        $this->app['auth']->guard()->logout();
        $this->flushSession();

        // Unauthenticated WITH valid token succeeds and returns RRD telemetry
        $this->get("/grapher/tv/noc-tv-1?token={$token}")->assertOk();
        $this->getJson("/grapher/api/tv/noc-tv-1/data?token={$token}&range=3h")
            ->assertOk()
            ->assertJsonPath('slug', 'noc-tv-1')
            ->assertJsonPath('range', '3h')
            ->assertJsonPath('panels.0.title', 'Border-1');

        // Wrong token fails
        $this->getJson('/grapher/api/tv/noc-tv-1/data?token=invalid')->assertForbidden();

        // Revoking token blocks unauthenticated access again
        $this->actingAs($admin)->deleteJson('/grapher/api/dashboards/noc-tv-1/token')
            ->assertOk()
            ->assertJsonPath('tvTokenEnabled', false);

        $this->app['auth']->guard()->logout();
        $this->flushSession();

        $this->getJson("/grapher/api/tv/noc-tv-1/data?token={$token}")->assertForbidden();
    }

    public function test_playlist_token_allows_scoped_carousel_and_blocks_unlisted_dashboards(): void
    {
        $admin = $this->makeUser('Admin', ['admin']);

        $d1 = $this->actingAs($admin)->postJson('/grapher/api/dashboards', [
            'title' => 'Slide A',
            'slug' => 'slide-a',
            'carouselEnabled' => true,
            'panels' => [['title' => 'P1', 'type' => 'single', 'portIds' => [1]]],
        ])->assertCreated()->json('dashboard.id');

        $d2 = $this->actingAs($admin)->postJson('/grapher/api/dashboards', [
            'title' => 'Slide B',
            'slug' => 'slide-b',
            'carouselEnabled' => true,
            'panels' => [['title' => 'P2', 'type' => 'single', 'portIds' => [2]]],
        ])->assertCreated()->json('dashboard.id');

        $this->actingAs($admin)->postJson('/grapher/api/dashboards', [
            'title' => 'Private Slide C',
            'slug' => 'slide-c',
            'carouselEnabled' => true,
            'panels' => [['title' => 'P3', 'type' => 'single', 'portIds' => [3]]],
        ])->assertCreated();

        $playlistRes = $this->actingAs($admin)->postJson('/grapher/api/tv-tokens', [
            'name' => 'NOC Wall 1',
            'dashboardIds' => [$d1, $d2],
        ]);
        $playlistRes->assertCreated();
        $playlistToken = (string) $playlistRes->json('token');
        $playlistId = (int) $playlistRes->json('item.id');

        $this->app['auth']->guard()->logout();
        $this->flushSession();

        // Allowed slides succeed and carouselSlides only exposes slide-a & slide-b (not slide-c)
        $viewRes = $this->get("/grapher/tv/slide-a?token={$playlistToken}");
        $viewRes->assertOk();
        $viewRes->assertSee('slide-b');
        $viewRes->assertDontSee('slide-c');

        $this->getJson("/grapher/api/tv/slide-b/data?token={$playlistToken}")->assertOk();

        // Unlisted slide-c is forbidden
        $this->getJson("/grapher/api/tv/slide-c/data?token={$playlistToken}")->assertForbidden();

        // Revoking playlist token blocks access
        $this->actingAs($admin)->deleteJson("/grapher/api/tv-tokens/{$playlistId}")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->app['auth']->guard()->logout();
        $this->flushSession();

        $this->getJson("/grapher/api/tv/slide-a/data?token={$playlistToken}")->assertForbidden();
    }
}
