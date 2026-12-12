<?php

declare(strict_types=1);

namespace BadRush\Grapher\Data;

final readonly class RrdSeries
{
    /**
     * @param  list<int>  $timestamps
     * @param  list<float|null>  $inBps
     * @param  list<float|null>  $outBps
     */
    public function __construct(
        public array $timestamps,
        public array $inBps,
        public array $outBps,
        public int $stepSeconds = 60,
        public ?string $error = null,
    ) {}

    public static function empty(?string $error = null): self
    {
        return new self([], [], [], 60, $error);
    }

    public function latestValidTimestamp(): ?int
    {
        for ($i = count($this->timestamps) - 1; $i >= 0; $i--) {
            if (($this->inBps[$i] ?? null) !== null || ($this->outBps[$i] ?? null) !== null) {
                return $this->timestamps[$i];
            }
        }

        return null;
    }
}
