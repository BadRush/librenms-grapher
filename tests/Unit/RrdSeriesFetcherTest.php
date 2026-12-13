<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Unit;

use BadRush\Grapher\Data\RrdSeriesFetcher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class RrdSeriesFetcherTest extends TestCase
{
    public function test_parse_fetch_output_preserves_nan_as_null_and_scales_octets(): void
    {
        $stdout = <<<'OUT'
                        INOCTETS            OUTOCTETS

1700000000: 1.0000000000e+08 2.5000000000e+07
1700000060: -nan -nan
1700000120: 1.5000000000e+08 3.0000000000e+07
OUT;

        $series = RrdSeriesFetcher::parseFetchOutput($stdout);

        self::assertSame([1700000000, 1700000060, 1700000120], $series->timestamps);
        self::assertSame(60, $series->stepSeconds);
        self::assertSame([800_000_000.0, null, 1_200_000_000.0], $series->inBps);
        self::assertSame([200_000_000.0, null, 240_000_000.0], $series->outBps);
        self::assertSame(1700000120, $series->latestValidTimestamp());
    }

    public function test_resolve_safe_path_blocks_traversal(): void
    {
        $dir = sys_get_temp_dir().'/grapher-jail-'.uniqid('', true);
        mkdir($dir.'/rtr1', 0750, true);
        touch($dir.'/rtr1/port-id10.rrd');

        try {
            $fetcher = new RrdSeriesFetcher($dir);

            self::assertNotNull($fetcher->resolveSafePath('rtr1/port-id10.rrd'));
            self::assertNull($fetcher->resolveSafePath('../etc/passwd'));
            self::assertNull($fetcher->resolveSafePath('/etc/passwd'));
            self::assertNull($fetcher->resolveSafePath("rtr1/port-id10.rrd\0.png"));
        } finally {
            @unlink($dir.'/rtr1/port-id10.rrd');
            @rmdir($dir.'/rtr1');
            @rmdir($dir);
        }
    }

    public function test_fetch_reads_real_rrd_file_via_rrdtool(): void
    {
        $which = new Process(['which', 'rrdtool']);
        $which->run();
        if (! $which->isSuccessful()) {
            self::markTestSkipped('rrdtool binary not available.');
        }

        $dir = sys_get_temp_dir().'/grapher-rrd-'.uniqid('', true);
        mkdir($dir.'/rtr-border1', 0750, true);
        $rrdFile = $dir.'/rtr-border1/port-id101.rrd';

        $base = 1700000040;
        $create = new Process([
            'rrdtool', 'create', $rrdFile,
            '--start', (string) ($base - 120),
            '--step', '60',
            'DS:INOCTETS:GAUGE:120:0:U',
            'DS:OUTOCTETS:GAUGE:120:0:U',
            'RRA:AVERAGE:0.5:1:20',
        ]);
        $create->mustRun();

        (new Process(['rrdtool', 'update', $rrdFile, ($base - 60).':125000000:25000000']))->mustRun();
        (new Process(['rrdtool', 'update', $rrdFile, ($base).':125000000:25000000']))->mustRun();
        (new Process(['rrdtool', 'update', $rrdFile, ($base + 60).':150000000:30000000']))->mustRun();

        try {
            $fetcher = new RrdSeriesFetcher($dir);
            $series = $fetcher->fetch('rtr-border1/port-id101.rrd', $base - 60, $base + 60);

            self::assertNull($series->error);
            self::assertNotEmpty($series->timestamps);
            self::assertNotNull($series->latestValidTimestamp());
            self::assertEqualsWithDelta(1_000_000_000.0, $series->inBps[0] ?? 0.0, 1000.0);

            $batch = $fetcher->fetchMany([
                101 => 'rtr-border1/port-id101.rrd',
                999 => '../etc/passwd',
            ], $base - 60, $base + 60, concurrency: 2);

            self::assertArrayHasKey(101, $batch);
            self::assertArrayHasKey(999, $batch);
            self::assertNull($batch[101]->error);
            self::assertNotNull($batch[999]->error);
        } finally {
            @unlink($rrdFile);
            @rmdir($dir.'/rtr-border1');
            @rmdir($dir);
        }
    }
}
