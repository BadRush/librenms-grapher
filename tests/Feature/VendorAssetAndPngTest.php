<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Feature;

use BadRush\Grapher\Data\PortRepositoryInterface;
use BadRush\Grapher\Data\PortSnapshot;
use BadRush\Grapher\Data\RrdSeriesFetcher;
use BadRush\Grapher\Data\SeriesAggregator;
use BadRush\Grapher\Models\GrapherAsset;
use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Services\AssetStorageService;
use BadRush\Grapher\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;

final class VendorAssetAndPngTest extends TestCase
{
    private string $rrdDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rrdDir = sys_get_temp_dir().'/grapher-png-'.uniqid('', true);
        mkdir($this->rrdDir.'/rtr-core', 0750, true);

        $now = time();
        $nowAligned = (int) floor($now / 60) * 60;
        $file = $this->rrdDir.'/rtr-core/port-id501.rrd';
        (new Process([
            'rrdtool', 'create', $file,
            '--start', (string) ($nowAligned - 600),
            '--step', '60',
            'DS:INOCTETS:GAUGE:120:0:U',
            'DS:OUTOCTETS:GAUGE:120:0:U',
            'RRA:AVERAGE:0.5:1:30',
        ]))->mustRun();
        foreach ([$nowAligned - 180, $nowAligned - 120, $nowAligned - 60] as $ts) {
            (new Process(['rrdtool', 'update', $file, "{$ts}:125000000:25000000"]))->mustRun();
        }

        $repo = new readonly class implements PortRepositoryInterface
        {
            public function findById(int $portId): ?PortSnapshot
            {
                return $portId === 501
                    ? new PortSnapshot(501, 1, 'rtr-core', 'Border-1', 'Indosat', 125_000_000, 25_000_000, 10_000_000_000, true, true, time() - 20)
                    : null;
            }

            public function findMany(array $portIds): array
            {
                $snap = $this->findById(501);

                return $snap !== null && in_array(501, $portIds, true) ? [501 => $snap] : [];
            }
        };

        $this->app->instance(PortRepositoryInterface::class, $repo);
        $this->app->instance(RrdSeriesFetcher::class, new RrdSeriesFetcher($this->rrdDir));
        $this->app->instance(SeriesAggregator::class, new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir)));
    }

    protected function tearDown(): void
    {
        @unlink($this->rrdDir.'/rtr-core/port-id501.rrd');
        @rmdir($this->rrdDir.'/rtr-core');
        @rmdir($this->rrdDir);
        parent::tearDown();
    }

    public function test_vendor_icon_upload_rejects_svg_and_accepts_png_with_public_serving(): void
    {
        $admin = $this->makeUser('noc-admin', ['admin']);

        // Reject SVG
        $svg = UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($admin)
            ->postJson('/grapher/api/assets', ['kind' => 'vendor', 'file' => $svg])
            ->assertStatus(422);

        // Accept valid PNG
        $png = UploadedFile::fake()->image('indosat.png', 32, 32);
        $res = $this->actingAs($admin)
            ->postJson('/grapher/api/assets', ['kind' => 'vendor', 'file' => $png])
            ->assertStatus(201);

        $assetId = (int) $res->json('asset.id');
        self::assertGreaterThan(0, $assetId);
        self::assertSame('/grapher/vendor-icons/'.$assetId, $res->json('asset.url'));

        // Publicly readable for TV displays & ETag 304
        $this->app['auth']->guard()->logout();
        $this->flushSession();

        $imgRes = $this->get('/grapher/vendor-icons/'.$assetId)->assertOk();
        self::assertSame('image/png', $imgRes->headers->get('Content-Type'));
        $etag = (string) $imgRes->headers->get('ETag');
        $this->withHeaders(['If-None-Match' => $etag])
            ->get('/grapher/vendor-icons/'.$assetId)
            ->assertStatus(304);
    }

    public function test_dashboard_and_panel_png_endpoints_respect_tv_token_and_render_valid_png(): void
    {
        $admin = $this->makeUser('noc-admin', ['admin']);

        $pngImg = imagecreatetruecolor(16, 16);
        self::assertNotFalse($pngImg);
        ob_start();
        imagepng($pngImg);
        $rawIcon = (string) ob_get_clean();
        imagedestroy($pngImg);

        /** @var AssetStorageService $storage */
        $storage = $this->app->make(AssetStorageService::class);
        $asset = $storage->storeSanitizedBytes($rawIcon, 'telin.png', GrapherAsset::KIND_VENDOR, 1);

        $created = $this->actingAs($admin)
            ->postJson('/grapher/api/dashboards', [
                'title' => 'PNG NOC Wallboard',
                'layoutCols' => 2,
                'defaultTimeframe' => '3h',
                'theme' => 'dark',
                'panels' => [
                    [
                        'title' => 'Border-1',
                        'iconAssetId' => $asset->id,
                        'type' => 'single',
                        'portIds' => [501],
                        'capacity' => ['source' => 'ifSpeed', 'bps' => 10_000_000_000],
                    ],
                ],
            ])
            ->assertStatus(201);

        $slug = (string) $created->json('dashboard.slug');
        $panelId = (int) $created->json('dashboard.panels.0.id');

        $tokenRes = $this->actingAs($admin)
            ->postJson("/grapher/api/dashboards/{$slug}/token/rotate")
            ->assertOk();
        $tvUrl = (string) $tokenRes->json('tvUrl');
        parse_str((string) parse_url($tvUrl, PHP_URL_QUERY), $q);
        $token = (string) ($q['token'] ?? '');

        $this->app['auth']->guard()->logout();
        $this->flushSession();

        // Denied without token
        $this->get("/grapher/tv/{$slug}.png")->assertStatus(403);
        $this->get("/grapher/tv/{$slug}/panel/{$panelId}.png")->assertStatus(403);

        // Allowed with token (dashboard PNG + light theme panel PNG)
        $dashRes = $this->get("/grapher/tv/{$slug}.png?token={$token}")->assertOk();
        self::assertSame('image/png', $dashRes->headers->get('Content-Type'));
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", (string) $dashRes->getContent());

        $panelRes = $this->get("/grapher/tv/{$slug}/panel/{$panelId}.png?token={$token}&theme=light")->assertOk();
        self::assertSame('image/png', $panelRes->headers->get('Content-Type'));
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", (string) $panelRes->getContent());

        $etag = (string) $panelRes->headers->get('ETag');
        $this->withHeaders(['If-None-Match' => $etag])
            ->get("/grapher/tv/{$slug}/panel/{$panelId}.png?token={$token}&theme=light")
            ->assertStatus(304);

        // Ensure dashboard model exists
        self::assertNotNull(GrapherDashboard::query()->where('slug', $slug)->first());
    }
}
