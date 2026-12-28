<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Unit;

use BadRush\Grapher\Document\CapacityDef;
use BadRush\Grapher\Document\DashboardDocument;
use BadRush\Grapher\Document\DocumentValidator;
use BadRush\Grapher\Document\PanelDef;
use BadRush\Grapher\Document\ScaleDef;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    public function test_capacity_def_is_symmetric(): void
    {
        $cap = CapacityDef::fromArray([
            'source' => 'manual',
            'inBps' => 20_000_000_000.0,
            'outBps' => 5_000_000_000.0,
        ]);

        $arr = $cap->toArray();
        self::assertSame('manual', $arr['source']);
        self::assertSame(20_000_000_000.0, $arr['bps']);
        self::assertSame($arr['inBps'], $arr['outBps']);
    }

    public function test_clean_scale_resolves_expected_threshold_colors(): void
    {
        $scale = ScaleDef::cleanDefault();

        self::assertSame('Clean', $scale->name);
        self::assertSame('#22c55e', $scale->resolveHex(25.0));
        self::assertSame('#84cc16', $scale->resolveHex(60.0));
        self::assertSame('#f59e0b', $scale->resolveHex(78.0));
        self::assertSame('#f97316', $scale->resolveHex(90.0));
        self::assertSame('#ef4444', $scale->resolveHex(98.0));
    }

    public function test_dashboard_document_defaults_to_3h_and_carousel_off(): void
    {
        $doc = DashboardDocument::fromArray([
            'title' => 'Upstream & IIX',
            'panels' => [
                [
                    'title' => 'Border-1 Indosat',
                    'type' => 'single',
                    'portIds' => [101],
                ],
            ],
        ]);

        self::assertSame('3h', $doc->defaultTimeframe);
        self::assertFalse($doc->carouselEnabled);
        self::assertSame('sage-slate', $doc->colorPalette);
        self::assertSame('gradient', $doc->graphStyle);
        self::assertSame('smooth', $doc->curveMode);
        self::assertSame('normal', $doc->lineWidth);
        self::assertCount(2, $doc->scales);
        self::assertSame('Clean', $doc->scales[0]->name);
        self::assertSame('Clean', $doc->panels[0]->scaleName);
        self::assertSame(PanelDef::METRIC_IN, $doc->panels[0]->overlayMetric);
        self::assertTrue($doc->panels[0]->show95th);
    }

    public function test_dashboard_document_accepts_3d_and_30d_timeframes(): void
    {
        $validator = new DocumentValidator;

        foreach (['3d', '30d'] as $tf) {
            self::assertSame([], $validator->validate([
                'title' => 'Backbone',
                'defaultTimeframe' => $tf,
                'colorPalette' => 'nord-matte',
                'graphStyle' => 'in-fill-out-line',
                'curveMode' => 'smooth',
                'lineWidth' => 'bold',
                'panels' => [
                    ['title' => 'Core-1', 'type' => 'single', 'portIds' => [101]],
                ],
            ]));
        }

        $badPalette = $validator->validate([
            'title' => 'Backbone',
            'colorPalette' => 'neon-invalid',
            'customInColor' => 'not-a-hex',
            'graphStyle' => 'sparkle',
            'curveMode' => 'cubic',
            'lineWidth' => 'huge',
            'panels' => [['title' => 'Core-1', 'type' => 'single', 'portIds' => [101]]],
        ]);
        self::assertCount(5, $badPalette);
    }

    public function test_validator_rejects_invalid_timeframe_and_empty_ports(): void
    {
        $validator = new DocumentValidator;

        $errors = $validator->validate([
            'title' => '',
            'defaultTimeframe' => '2h',
            'panels' => [
                [
                    'title' => 'Empty Panel',
                    'type' => 'single',
                    'portIds' => [],
                ],
            ],
        ]);

        self::assertNotEmpty($errors);
        self::assertCount(3, $errors);
    }
}
