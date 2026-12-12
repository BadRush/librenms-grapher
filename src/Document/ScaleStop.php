<?php

declare(strict_types=1);

namespace BadRush\Grapher\Document;

final readonly class ScaleStop
{
    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    public function __construct(
        public float $minPct,
        public float $maxPct,
        public array $rgb,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $rawRgb = is_array($data['rgb'] ?? null) ? array_values($data['rgb']) : [192, 192, 192];
        $r = max(0, min(255, (int) ($rawRgb[0] ?? 192)));
        $g = max(0, min(255, (int) ($rawRgb[1] ?? 192)));
        $b = max(0, min(255, (int) ($rawRgb[2] ?? 192)));

        return new self(
            minPct: (float) ($data['minPct'] ?? 0.0),
            maxPct: (float) ($data['maxPct'] ?? 100.0),
            rgb: [$r, $g, $b],
        );
    }

    /**
     * @return array{minPct: float, maxPct: float, rgb: array{0: int, 1: int, 2: int}}
     */
    public function toArray(): array
    {
        return [
            'minPct' => $this->minPct,
            'maxPct' => $this->maxPct,
            'rgb' => $this->rgb,
        ];
    }

    public function toHex(): string
    {
        return sprintf('#%02x%02x%02x', $this->rgb[0], $this->rgb[1], $this->rgb[2]);
    }
}
