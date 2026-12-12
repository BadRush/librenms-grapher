<?php

declare(strict_types=1);

namespace BadRush\Grapher\Document;

/**
 * Symmetric link capacity definition (inBps === outBps) matching Weathermap-v2 source semantics.
 */
final readonly class CapacityDef
{
    public const string SOURCE_IFSPEED = 'ifSpeed';

    public const string SOURCE_MANUAL = 'manual';

    public function __construct(
        public string $source = self::SOURCE_IFSPEED,
        public float $bps = 1_000_000_000.0,
    ) {}

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function fromArray(?array $data): self
    {
        if ($data === null) {
            return new self;
        }

        $source = is_string($data['source'] ?? null) ? $data['source'] : self::SOURCE_IFSPEED;
        if (! in_array($source, [self::SOURCE_IFSPEED, self::SOURCE_MANUAL], true)) {
            $source = self::SOURCE_IFSPEED;
        }

        $rawBps = $data['bps'] ?? $data['inBps'] ?? null;
        $bps = is_numeric($rawBps) && (float) $rawBps > 0
            ? (float) $rawBps
            : 1_000_000_000.0;

        return new self($source, $bps);
    }

    /**
     * @return array{source: string, bps: float, inBps: float, outBps: float}
     */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'bps' => $this->bps,
            'inBps' => $this->bps,
            'outBps' => $this->bps,
        ];
    }
}
