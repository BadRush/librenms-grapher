<?php

declare(strict_types=1);

namespace BadRush\Grapher\Data;

use Symfony\Component\Process\Process;

/**
 * Reads full RRD time-series windows via `rrdtool fetch` using strict array arguments (no shell),
 * supporting LibreNMS rrdcached via `--daemon` and enforcing a strict realpath jail inside `rrd_dir`.
 */
final class RrdSeriesFetcher
{
    public function __construct(
        private readonly string $rrdDir,
        private readonly string $rrdtoolBin = 'rrdtool',
        private readonly ?string $rrdcached = null,
        private readonly int $timeoutSeconds = 5,
    ) {}

    public function fetch(
        string $relativePath,
        int $start,
        int $end,
        string $dsIn = 'INOCTETS',
        string $dsOut = 'OUTOCTETS',
        string $cf = 'AVERAGE',
    ): RrdSeries {
        $resolved = $this->resolveSafePath($relativePath);
        if ($resolved === null) {
            return RrdSeries::empty('Invalid or out-of-bounds RRD path.');
        }

        $isRemoteDaemon = $this->rrdcached !== null
            && $this->rrdcached !== ''
            && ! str_starts_with($this->rrdcached, 'unix:')
            && ! str_starts_with($this->rrdcached, '/');

        if (! $isRemoteDaemon && ! is_file($resolved)) {
            return RrdSeries::empty("RRD file not found: {$relativePath}");
        }

        $safeEnd = max($start + 60, $end);
        $args = [
            $this->rrdtoolBin,
            'fetch',
            $isRemoteDaemon ? ltrim($relativePath, '/') : $resolved,
            $cf,
            '--start',
            (string) $start,
            '--end',
            (string) $safeEnd,
        ];

        if ($this->rrdcached !== null && $this->rrdcached !== '') {
            $args[] = '--daemon';
            $args[] = $this->rrdcached;
        }

        $process = new Process($args);
        $process->setTimeout(max(2, $this->timeoutSeconds));
        $process->run();

        if (! $process->isSuccessful()) {
            return RrdSeries::empty('rrdtool fetch failed: '.trim($process->getErrorOutput()));
        }

        return self::parseFetchOutput($process->getOutput(), $dsIn, $dsOut);
    }

    /**
     * Fetch multiple RRD files concurrently using a bounded process pool (default max 4)
     * to cut multi-port dashboard latency without overloading disk I/O or rrdcached.
     *
     * @param  array<int, string>  $pathsByKey  keyed by port_id
     * @return array<int, RrdSeries>
     */
    public function fetchMany(
        array $pathsByKey,
        int $start,
        int $end,
        int $concurrency = 4,
        string $dsIn = 'INOCTETS',
        string $dsOut = 'OUTOCTETS',
        string $cf = 'AVERAGE',
    ): array {
        if ($pathsByKey === []) {
            return [];
        }

        $maxConcurrent = max(1, min(16, $concurrency));
        $safeEnd = max($start + 60, $end);
        $isRemoteDaemon = $this->rrdcached !== null
            && $this->rrdcached !== ''
            && ! str_starts_with($this->rrdcached, 'unix:')
            && ! str_starts_with($this->rrdcached, '/');

        $results = [];
        /** @var list<array{key: int, args: list<string>}> $queue */
        $queue = [];

        foreach ($pathsByKey as $key => $relativePath) {
            $resolved = $this->resolveSafePath($relativePath);
            if ($resolved === null) {
                $results[$key] = RrdSeries::empty('Invalid or out-of-bounds RRD path.');

                continue;
            }
            if (! $isRemoteDaemon && ! is_file($resolved)) {
                $results[$key] = RrdSeries::empty("RRD file not found: {$relativePath}");

                continue;
            }

            $args = [
                $this->rrdtoolBin,
                'fetch',
                $isRemoteDaemon ? ltrim($relativePath, '/') : $resolved,
                $cf,
                '--start',
                (string) $start,
                '--end',
                (string) $safeEnd,
            ];
            if ($this->rrdcached !== null && $this->rrdcached !== '') {
                $args[] = '--daemon';
                $args[] = $this->rrdcached;
            }
            $queue[] = ['key' => $key, 'args' => $args];
        }

        /** @var array<int, Process> $running */
        $running = [];

        while ($queue !== [] || $running !== []) {
            while (count($running) < $maxConcurrent && $queue !== []) {
                $job = array_shift($queue);
                $proc = new Process($job['args']);
                $proc->setTimeout(max(2, $this->timeoutSeconds));
                $proc->start();
                $running[$job['key']] = $proc;
            }

            $finishedAny = false;
            foreach ($running as $key => $proc) {
                try {
                    $proc->checkTimeout();
                } catch (\Throwable $e) {
                    $results[$key] = RrdSeries::empty('rrdtool fetch timed out: '.$e->getMessage());
                    unset($running[$key]);
                    $finishedAny = true;

                    continue;
                }

                if (! $proc->isRunning()) {
                    $results[$key] = $proc->isSuccessful()
                        ? self::parseFetchOutput($proc->getOutput(), $dsIn, $dsOut)
                        : RrdSeries::empty('rrdtool fetch failed: '.trim($proc->getErrorOutput()));
                    unset($running[$key]);
                    $finishedAny = true;
                }
            }

            if (! $finishedAny) {
                usleep(5000);
            }
        }

        return $results;
    }

    /**
     * Resolve a relative RRD path strictly within `$this->rrdDir`. Returns null on traversal attempts.
     */
    public function resolveSafePath(string $relativePath): ?string
    {
        $clean = str_replace('\\', '/', trim($relativePath));
        if ($clean === '' || str_starts_with($clean, '/') || str_contains($clean, "\0")) {
            return null;
        }

        $segments = explode('/', $clean);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        $baseReal = realpath($this->rrdDir);
        if ($baseReal === false) {
            return null;
        }

        $candidate = $baseReal.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments);
        if (file_exists($candidate)) {
            $realCandidate = realpath($candidate);
            if ($realCandidate === false || ! str_starts_with($realCandidate, $baseReal.DIRECTORY_SEPARATOR)) {
                return null;
            }

            return $realCandidate;
        }

        return $candidate;
    }

    /**
     * Parse full `rrdtool fetch` stdout into aligned timestamps and bps series, preserving NaN as null.
     */
    public static function parseFetchOutput(
        string $output,
        string $dsIn = 'INOCTETS',
        string $dsOut = 'OUTOCTETS',
    ): RrdSeries {
        $lines = preg_split('/\r?\n/', trim($output));
        if ($lines === false || $lines === []) {
            return RrdSeries::empty('Empty rrdtool output.');
        }

        $headers = null;
        $timestamps = [];
        $rawRows = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            if ($headers === null && ! str_contains($trimmed, ':')) {
                $parts = preg_split('/\s+/', $trimmed);
                if (is_array($parts)) {
                    $headers = $parts;
                }

                continue;
            }

            if (preg_match('/^(\d+):\s*(.+)$/', $trimmed, $m) === 1) {
                $ts = (int) $m[1];
                $vals = preg_split('/\s+/', trim($m[2]));
                if (is_array($vals)) {
                    $timestamps[] = $ts;
                    $rawRows[] = $vals;
                }
            }
        }

        if ($headers === null || $timestamps === []) {
            return RrdSeries::empty('No data rows in rrdtool output.');
        }

        $inIdx = array_search($dsIn, $headers, true);
        $outIdx = array_search($dsOut, $headers, true);

        if ($inIdx === false) {
            return RrdSeries::empty("RRD dataset '{$dsIn}' not found.");
        }
        if ($outIdx === false) {
            return RrdSeries::empty("RRD dataset '{$dsOut}' not found.");
        }

        $inScale = str_contains(strtoupper($dsIn), 'OCTETS') ? 8.0 : 1.0;
        $outScale = str_contains(strtoupper($dsOut), 'OCTETS') ? 8.0 : 1.0;

        $inBps = [];
        $outBps = [];

        foreach ($rawRows as $vals) {
            $rawIn = $vals[$inIdx] ?? 'nan';
            $rawOut = $vals[$outIdx] ?? 'nan';

            $inValid = is_numeric($rawIn) && ! is_nan((float) $rawIn);
            $outValid = is_numeric($rawOut) && ! is_nan((float) $rawOut);

            $inBps[] = $inValid ? max(0.0, (float) $rawIn * $inScale) : null;
            $outBps[] = $outValid ? max(0.0, (float) $rawOut * $outScale) : null;
        }

        $step = 60;
        if (count($timestamps) >= 2) {
            $diff = $timestamps[1] - $timestamps[0];
            if ($diff > 0) {
                $step = $diff;
            }
        }

        return new RrdSeries($timestamps, $inBps, $outBps, $step);
    }
}
