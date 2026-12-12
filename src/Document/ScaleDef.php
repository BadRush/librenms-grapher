<?php

declare(strict_types=1);

namespace BadRush\Grapher\Document;

final readonly class ScaleDef
{
    /**
     * @param  list<ScaleStop>  $stops
     */
    public function __construct(
        public string $name,
        public array $stops,
    ) {}

    /**
     * Default Clean ISP utilization color scale.
     */
    public static function cleanDefault(): self
    {
        return new self(
            name: 'Clean',
            stops: [
                new ScaleStop(0.0, 50.0, [34, 197, 94]),
                new ScaleStop(50.0, 70.0, [132, 204, 22]),
                new ScaleStop(70.0, 85.0, [245, 158, 11]),
                new ScaleStop(85.0, 95.0, [249, 115, 22]),
                new ScaleStop(95.0, 100.0, [239, 68, 68]),
            ],
        );
    }

    /**
     * Classic PHP Network Weathermap 0.98a default color scale.
     */
    public static function classicDefault(): self
    {
        return new self(
            name: 'DEFAULT',
            stops: [
                new ScaleStop(0.0, 0.0, [192, 192, 192]),
                new ScaleStop(0.0, 1.0, [255, 255, 255]),
                new ScaleStop(1.0, 10.0, [140, 0, 255]),
                new ScaleStop(10.0, 25.0, [32, 32, 255]),
                new ScaleStop(25.0, 40.0, [0, 192, 255]),
                new ScaleStop(40.0, 55.0, [0, 240, 0]),
                new ScaleStop(55.0, 70.0, [240, 240, 0]),
                new ScaleStop(70.0, 85.0, [255, 192, 0]),
                new ScaleStop(85.0, 100.0, [255, 0, 0]),
            ],
        );
    }

    public function resolveHex(float $pct): string
    {
        $clamped = max(0.0, min(100.0, $pct));
        foreach ($this->stops as $stop) {
            if ($clamped >= $stop->minPct && $clamped <= $stop->maxPct) {
                return $stop->toHex();
            }
        }

        if ($this->stops === []) {
            return '#22c55e';
        }

        return $this->stops[array_key_last($this->stops)]->toHex();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $name = is_string($data['name'] ?? null) && trim($data['name']) !== ''
            ? trim($data['name'])
            : 'Clean';

        $stops = [];
        if (is_array($data['stops'] ?? null)) {
            foreach ($data['stops'] as $stop) {
                if (is_array($stop)) {
                    $stops[] = ScaleStop::fromArray($stop);
                }
            }
        }

        if ($stops === []) {
            return $name === 'DEFAULT' ? self::classicDefault() : self::cleanDefault();
        }

        return new self($name, $stops);
    }

    /**
     * @return array{name: string, stops: list<array{minPct: float, maxPct: float, rgb: array{0: int, 1: int, 2: int}}>}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'stops' => array_map(static fn (ScaleStop $s): array => $s->toArray(), $this->stops),
        ];
    }
}
