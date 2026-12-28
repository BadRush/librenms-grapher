<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Unit;

use BadRush\Grapher\Models\GrapherAsset;
use BadRush\Grapher\Render\GdPngRenderer;
use BadRush\Grapher\Services\AssetStorageService;
use BadRush\Grapher\Tests\TestCase;

final class GdPngRendererTest extends TestCase
{
    public function test_renders_single_panel_in_dark_and_light_themes_with_vendor_icon(): void
    {
        $iconImg = imagecreatetruecolor(80, 24);
        self::assertNotFalse($iconImg);
        $blue = imagecolorallocate($iconImg, 37, 99, 235);
        self::assertNotFalse($blue);
        imagefilledrectangle($iconImg, 0, 0, 79, 23, $blue);
        ob_start();
        imagepng($iconImg);
        $rawIcon = (string) ob_get_clean();
        imagedestroy($iconImg);

        /** @var AssetStorageService $storage */
        $storage = $this->app->make(AssetStorageService::class);
        $asset = $storage->storeSanitizedBytes($rawIcon, 'indosat.png', GrapherAsset::KIND_VENDOR, 1);

        /** @var GdPngRenderer $renderer */
        $renderer = $this->app->make(GdPngRenderer::class);
        $now = 1700000400;
        $panel = [
            'id' => 1,
            'title' => 'IPT - SDI',
            'iconAssetId' => $asset->id,
            'type' => 'single',
            'yAxisMode' => 'auto',
            'show95th' => false,
            'colSpan' => 1,
            'capacityBps' => 5_000_000_000.0,
            'utilizationPct' => 36.0,
            'scaleColor' => '#22c55e',
            'status' => 'up',
            'staleMinutes' => null,
            'timestamps' => [$now - 900, $now - 600, $now - 300, $now],
            'inBps' => [1_500_000_000.0, 600_000_000.0, 1_800_000_000.0, 1_700_000_000.0],
            'outBps' => [600_000_000.0, 1_400_000_000.0, 720_000_000.0, 680_000_000.0],
            'stats' => [
                'in' => ['cur' => 1_700_000_000.0, 'avg' => 1_666_666_666.0, 'max' => 1_800_000_000.0, 'p95' => 1_800_000_000.0],
                'out' => ['cur' => 680_000_000.0, 'avg' => 666_666_666.0, 'max' => 720_000_000.0, 'p95' => 720_000_000.0],
            ],
        ];

        foreach (['dark', 'light'] as $theme) {
            foreach (['gradient', 'in-fill-out-line', 'mirrored', 'lines'] as $style) {
                $png = $renderer->renderPanel(
                    panel: $panel,
                    rangeLabel: '3h',
                    theme: $theme,
                    timezone: 'Asia/Jakarta',
                    colorPalette: 'sage-slate',
                    graphStyle: $style,
                    curveMode: $style === 'lines' ? 'linear' : 'smooth',
                    lineWidth: $style === 'in-fill-out-line' ? 'bold' : 'normal',
                );
                self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
                $info = getimagesizefromstring($png);
                self::assertIsArray($info);
                self::assertSame(640, $info[0]);
                self::assertSame(310, $info[1]);
            }
        }

        $dashPng = $renderer->renderDashboard([
            'title' => 'Upstream & IIX',
            'range' => '3h',
            'generatedAt' => $now,
            'panels' => [$panel],
        ], 3, 'light', 'Asia/Jakarta');

        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $dashPng);
    }
}
