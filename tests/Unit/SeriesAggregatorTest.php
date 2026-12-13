<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Unit;

use BadRush\Grapher\Data\PortRepositoryInterface;
use BadRush\Grapher\Data\PortSnapshot;
use BadRush\Grapher\Data\RrdSeriesFetcher;
use BadRush\Grapher\Data\SeriesAggregator;
use BadRush\Grapher\Document\CapacityDef;
use BadRush\Grapher\Document\DashboardDocument;
use BadRush\Grapher\Document\PanelDef;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class SeriesAggregatorTest extends TestCase
{
    private string $rrdDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->rrdDir = sys_get_temp_dir().'/grapher-agg-'.uniqid('', true);
        mkdir($this->rrdDir.'/rtr-border1', 0750, true);
        mkdir($this->rrdDir.'/rtr-border2', 0750, true);
    }

    protected function tearDown(): void
    {
        foreach ([$this->rrdDir.'/rtr-border1/port-id101.rrd', $this->rrdDir.'/rtr-border2/port-id102.rrd'] as $f) {
            @unlink($f);
        }
        @rmdir($this->rrdDir.'/rtr-border1');
        @rmdir($this->rrdDir.'/rtr-border2');
        @rmdir($this->rrdDir);
        parent::tearDown();
    }

    public function test_aggregate_sums_aligned_buckets_and_ifspeed(): void
    {
        $now = 1700000400;
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 300, [
            $now - 180 => [100_000_000, 20_000_000],
            $now - 120 => [125_000_000, 25_000_000],
            $now - 60 => [150_000_000, 30_000_000],
        ]);
        $this->seedRrd($this->rrdDir.'/rtr-border2/port-id102.rrd', $now - 300, [
            $now - 180 => [50_000_000, 10_000_000],
            $now - 120 => [75_000_000, 15_000_000],
            $now - 60 => [100_000_000, 20_000_000],
        ]);

        $repo = $this->fakeRepo([
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 150_000_000, 30_000_000, 10_000_000_000, true, true, $now - 10),
            102 => new PortSnapshot(102, 2, 'rtr-border2', 'Border-2', 'Telin', 100_000_000, 20_000_000, 10_000_000_000, true, true, $now - 10),
        ]);

        $agg = new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir), stalenessSeconds: 360);
        $doc = DashboardDocument::fromArray(['title' => 'Test']);
        $panel = new PanelDef(
            title: 'Total Upstream',
            type: PanelDef::TYPE_AGGREGATE,
            portIds: [101, 102],
            capacity: new CapacityDef(CapacityDef::SOURCE_IFSPEED),
        );

        $res = $agg->buildPanelTelemetry($panel, $doc, $now - 180, $now - 60, $now);

        self::assertSame('up', $res['status']);
        self::assertSame(20_000_000_000.0, $res['capacityBps']);
        self::assertEqualsWithDelta(2_000_000_000.0, $res['stats']['in']['cur'], 1000.0);
        self::assertEqualsWithDelta(400_000_000.0, $res['stats']['out']['cur'], 1000.0);
    }

    public function test_overlay_both_returns_paired_solid_and_dashed_series(): void
    {
        $now = 1700000400;
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 300, [
            $now - 120 => [100_000_000, 25_000_000],
            $now - 60 => [100_000_000, 25_000_000],
        ]);
        $this->seedRrd($this->rrdDir.'/rtr-border2/port-id102.rrd', $now - 300, [
            $now - 120 => [80_000_000, 20_000_000],
            $now - 60 => [80_000_000, 20_000_000],
        ]);

        $repo = $this->fakeRepo([
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 100_000_000, 25_000_000, 10_000_000_000, true, true, $now - 10),
            102 => new PortSnapshot(102, 2, 'rtr-border2', 'Border-2', 'Telin', 80_000_000, 20_000_000, 10_000_000_000, true, true, $now - 10),
        ]);

        $agg = new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir));
        $doc = DashboardDocument::fromArray(['title' => 'Test']);
        $panel = new PanelDef(
            title: 'Border-1 vs Border-2 (In & Out)',
            type: PanelDef::TYPE_OVERLAY,
            portIds: [101, 102],
            overlayMetric: PanelDef::METRIC_BOTH,
        );

        $res = $agg->buildPanelTelemetry($panel, $doc, $now - 120, $now - 60, $now);

        self::assertCount(4, $res['overlaySeries']);
        self::assertFalse($res['overlaySeries'][0]['dashed']);
        self::assertTrue($res['overlaySeries'][1]['dashed']);
        self::assertSame($res['overlaySeries'][0]['color'], $res['overlaySeries'][1]['color']);
    }

    public function test_stale_detection_marks_panel_stale_when_rrd_tail_is_nan(): void
    {
        $now = 1700001000;
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 1020, [
            $now - 960 => [100_000_000, 20_000_000],
            $now - 900 => [100_000_000, 20_000_000],
        ]);

        $repo = $this->fakeRepo([
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 0, 0, 10_000_000_000, true, true, $now - 900),
        ]);

        $agg = new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir), stalenessSeconds: 360);
        $doc = DashboardDocument::fromArray(['title' => 'Test']);
        $panel = new PanelDef(title: 'Border-1', type: PanelDef::TYPE_SINGLE, portIds: [101]);

        $res = $agg->buildPanelTelemetry($panel, $doc, $now - 960, $now, $now);

        self::assertSame('stale', $res['status']);
        self::assertNull($res['stats']['in']['cur']);
        self::assertGreaterThanOrEqual(10, $res['staleMinutes']);
    }

    public function test_dashboard_telemetry_batches_and_deduplicates_port_lookups(): void
    {
        $now = 1700000400;
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 300, [
            $now - 120 => [100_000_000, 20_000_000],
            $now - 60 => [100_000_000, 20_000_000],
        ]);
        $this->seedRrd($this->rrdDir.'/rtr-border2/port-id102.rrd', $now - 300, [
            $now - 120 => [50_000_000, 10_000_000],
            $now - 60 => [50_000_000, 10_000_000],
        ]);

        $findManyCalls = 0;
        $map = [
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 100_000_000, 20_000_000, 10_000_000_000, true, true, $now - 10),
            102 => new PortSnapshot(102, 2, 'rtr-border2', 'Border-2', 'Telin', 50_000_000, 10_000_000, 10_000_000_000, true, true, $now - 10),
        ];

        $countingRepo = new class($map, $findManyCalls) implements PortRepositoryInterface
        {
            /** @param array<int, PortSnapshot> $map */
            public function __construct(private array $map, private int &$calls) {}

            public function findById(int $portId): ?PortSnapshot
            {
                return $this->map[$portId] ?? null;
            }

            public function findMany(array $portIds): array
            {
                $this->calls++;
                $out = [];
                foreach ($portIds as $id) {
                    if (isset($this->map[$id])) {
                        $out[$id] = $this->map[$id];
                    }
                }

                return $out;
            }
        };

        $doc = DashboardDocument::fromArray([
            'title' => 'Upstream Core',
            'panels' => [
                ['title' => 'Border-1', 'type' => 'single', 'portIds' => [101]],
                ['title' => 'Border-2', 'type' => 'single', 'portIds' => [102]],
                ['title' => 'Total Upstream', 'type' => 'aggregate', 'portIds' => [101, 102]],
                ['title' => 'Compare Upstream', 'type' => 'overlay', 'portIds' => [101, 102]],
            ],
        ]);

        $agg = new SeriesAggregator($countingRepo, new RrdSeriesFetcher($this->rrdDir));
        $result = $agg->buildDashboardTelemetry($doc, '15m', null, null, $now);

        self::assertCount(4, $result['panels']);
        self::assertSame(1, $findManyCalls);
    }

    public function test_single_panel_trims_unpolled_tail_and_keeps_cur(): void
    {
        $now = 1700000400;
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 300, [
            $now - 180 => [100_000_000, 20_000_000],
            $now - 120 => [125_000_000, 25_000_000],
            $now - 60 => [150_000_000, 30_000_000],
        ]);

        $repo = $this->fakeRepo([
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 0, 0, 10_000_000_000, true, true, $now - 200),
        ]);

        $agg = new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir));
        $doc = DashboardDocument::fromArray(['title' => 'Test']);
        $panel = new PanelDef(title: 'Border-1', type: PanelDef::TYPE_SINGLE, portIds: [101]);

        $res = $agg->buildPanelTelemetry($panel, $doc, $now - 300, $now, $now);

        self::assertSame('up', $res['status']);
        self::assertEqualsWithDelta(1_200_000_000.0, $res['stats']['in']['cur'], 1000.0);
        self::assertEqualsWithDelta(240_000_000.0, $res['stats']['out']['cur'], 1000.0);
        self::assertLessThanOrEqual($now - 60, $res['timestamps'][array_key_last($res['timestamps'])]);
        self::assertNotNull($res['inBps'][array_key_last($res['inBps'])]);
        self::assertNotNull($res['outBps'][array_key_last($res['outBps'])]);
    }

    public function test_aggregate_tail_is_cut_to_last_complete_bucket(): void
    {
        $now = 1700000400;
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 300, [
            $now - 180 => [100_000_000, 20_000_000],
            $now - 120 => [125_000_000, 25_000_000],
            $now - 60 => [150_000_000, 30_000_000],
        ]);
        $this->seedRrd($this->rrdDir.'/rtr-border2/port-id102.rrd', $now - 300, [
            $now - 180 => [50_000_000, 10_000_000],
            $now - 120 => [75_000_000, 15_000_000],
        ]);

        $repo = $this->fakeRepo([
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 0, 0, 10_000_000_000, true, true),
            102 => new PortSnapshot(102, 2, 'rtr-border2', 'Border-2', 'Telin', 0, 0, 10_000_000_000, true, true),
        ]);

        $agg = new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir));
        $doc = DashboardDocument::fromArray(['title' => 'Test']);
        $panel = new PanelDef(title: 'Total Upstream', type: PanelDef::TYPE_AGGREGATE, portIds: [101, 102]);

        $res = $agg->buildPanelTelemetry($panel, $doc, $now - 300, $now, $now);

        self::assertSame('up', $res['status']);
        self::assertSame($now - 120, $res['timestamps'][array_key_last($res['timestamps'])]);
        self::assertEqualsWithDelta(1_600_000_000.0, $res['stats']['in']['cur'], 1000.0);
        self::assertEqualsWithDelta(320_000_000.0, $res['stats']['out']['cur'], 1000.0);
    }

    public function test_dynamic_staleness_uses_two_steps_plus_grace(): void
    {
        $now = 1700000400;
        // Fresh: last valid bucket 120s ago (60s step -> auto threshold 180s)
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 300, [
            $now - 240 => [100_000_000, 20_000_000],
            $now - 180 => [100_000_000, 20_000_000],
            $now - 120 => [100_000_000, 20_000_000],
        ]);
        // Stale: last valid bucket 240s ago
        $this->seedRrd($this->rrdDir.'/rtr-border2/port-id102.rrd', $now - 420, [
            $now - 360 => [50_000_000, 10_000_000],
            $now - 300 => [50_000_000, 10_000_000],
            $now - 240 => [50_000_000, 10_000_000],
        ]);

        $repo = $this->fakeRepo([
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 0, 0, 10_000_000_000, true, true),
            102 => new PortSnapshot(102, 2, 'rtr-border2', 'Border-2', 'Telin', 0, 0, 10_000_000_000, true, true),
        ]);

        $agg = new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir), stalenessSeconds: 0);
        $doc = DashboardDocument::fromArray(['title' => 'Test']);

        $fresh = $agg->buildPanelTelemetry(
            new PanelDef(title: 'Border-1', type: PanelDef::TYPE_SINGLE, portIds: [101]),
            $doc, $now - 420, $now, $now,
        );
        $stale = $agg->buildPanelTelemetry(
            new PanelDef(title: 'Border-2', type: PanelDef::TYPE_SINGLE, portIds: [102]),
            $doc, $now - 420, $now, $now,
        );

        self::assertSame('up', $fresh['status']);
        self::assertEqualsWithDelta(800_000_000.0, $fresh['stats']['in']['cur'], 1000.0);
        self::assertSame('stale', $stale['status']);
        self::assertNull($stale['stats']['in']['cur']);
        self::assertSame(4, $stale['staleMinutes']);
    }

    public function test_down_member_does_not_hold_back_aggregate_tail(): void
    {
        $now = 1700000400;
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 300, [
            $now - 180 => [100_000_000, 20_000_000],
            $now - 120 => [100_000_000, 20_000_000],
            $now - 60 => [150_000_000, 30_000_000],
        ]);
        $this->seedRrd($this->rrdDir.'/rtr-border2/port-id102.rrd', $now - 300, [
            $now - 240 => [50_000_000, 10_000_000],
        ]);

        $repo = $this->fakeRepo([
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 0, 0, 10_000_000_000, true, true),
            102 => new PortSnapshot(102, 2, 'rtr-border2', 'Border-2', 'Telin', 0, 0, 10_000_000_000, false, true),
        ]);

        $agg = new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir));
        $doc = DashboardDocument::fromArray(['title' => 'Test']);
        $panel = new PanelDef(title: 'Total Upstream', type: PanelDef::TYPE_AGGREGATE, portIds: [101, 102]);

        $res = $agg->buildPanelTelemetry($panel, $doc, $now - 300, $now, $now);

        self::assertSame('up', $res['status']);
        self::assertSame($now - 60, $res['timestamps'][array_key_last($res['timestamps'])]);
        self::assertEqualsWithDelta(1_200_000_000.0, $res['stats']['in']['cur'], 1000.0);
    }

    public function test_overlay_series_share_trimmed_tail_and_report_cur(): void
    {
        $now = 1700000400;
        $this->seedRrd($this->rrdDir.'/rtr-border1/port-id101.rrd', $now - 300, [
            $now - 180 => [100_000_000, 20_000_000],
            $now - 120 => [100_000_000, 20_000_000],
            $now - 60 => [150_000_000, 30_000_000],
        ]);
        $this->seedRrd($this->rrdDir.'/rtr-border2/port-id102.rrd', $now - 300, [
            $now - 180 => [50_000_000, 10_000_000],
            $now - 120 => [75_000_000, 15_000_000],
        ]);

        $repo = $this->fakeRepo([
            101 => new PortSnapshot(101, 1, 'rtr-border1', 'Border-1', 'Indosat', 0, 0, 10_000_000_000, true, true),
            102 => new PortSnapshot(102, 2, 'rtr-border2', 'Border-2', 'Telin', 0, 0, 10_000_000_000, true, true),
        ]);

        $agg = new SeriesAggregator($repo, new RrdSeriesFetcher($this->rrdDir));
        $doc = DashboardDocument::fromArray(['title' => 'Test']);
        $panel = new PanelDef(
            title: 'Compare Upstream',
            type: PanelDef::TYPE_OVERLAY,
            portIds: [101, 102],
            overlayMetric: PanelDef::METRIC_IN,
        );

        $res = $agg->buildPanelTelemetry($panel, $doc, $now - 300, $now, $now);

        self::assertSame('up', $res['status']);
        self::assertSame($now - 120, $res['timestamps'][array_key_last($res['timestamps'])]);
        self::assertCount(2, $res['overlaySeries']);
        self::assertEqualsWithDelta(800_000_000.0, $res['overlaySeries'][0]['stats']['cur'], 1000.0);
        self::assertEqualsWithDelta(600_000_000.0, $res['overlaySeries'][1]['stats']['cur'], 1000.0);
    }

    /**
     * @param  array<int, array{0: int|float, 1: int|float}>  $points
     */
    private function seedRrd(string $file, int $start, array $points): void
    {
        (new Process([
            'rrdtool', 'create', $file,
            '--start', (string) $start,
            '--step', '60',
            'DS:INOCTETS:GAUGE:120:0:U',
            'DS:OUTOCTETS:GAUGE:120:0:U',
            'RRA:AVERAGE:0.5:1:60',
        ]))->mustRun();

        foreach ($points as $ts => [$in, $out]) {
            (new Process(['rrdtool', 'update', $file, "{$ts}:{$in}:{$out}"]))->mustRun();
        }
    }

    /**
     * @param  array<int, PortSnapshot>  $map
     */
    private function fakeRepo(array $map): PortRepositoryInterface
    {
        return new readonly class($map) implements PortRepositoryInterface
        {
            /** @param array<int, PortSnapshot> $map */
            public function __construct(private array $map) {}

            public function findById(int $portId): ?PortSnapshot
            {
                return $this->map[$portId] ?? null;
            }

            public function findMany(array $portIds): array
            {
                $out = [];
                foreach ($portIds as $id) {
                    if (isset($this->map[$id])) {
                        $out[$id] = $this->map[$id];
                    }
                }

                return $out;
            }
        };
    }
}
