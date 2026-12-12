<?php

declare(strict_types=1);

namespace BadRush\Grapher\Data;

final readonly class PortSnapshot
{
    public function __construct(
        public int $portId,
        public int $deviceId,
        public string $hostname,
        public string $label,
        public string $ifAlias,
        public float $inOctetsRate,
        public float $outOctetsRate,
        public float $speedBps,
        public bool $isOperUp,
        public bool $isDeviceUp,
        public ?int $pollTime = null,
    ) {}

    public function rrdRelativePath(): string
    {
        $safeHost = str_replace(['/', '\\', '..'], '', trim($this->hostname));

        return $safeHost.'/port-id'.$this->portId.'.rrd';
    }

    public function isDown(): bool
    {
        return ! $this->isDeviceUp || ! $this->isOperUp;
    }
}
