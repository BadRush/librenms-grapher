<?php

declare(strict_types=1);

namespace BadRush\Grapher\Document;

final readonly class DashboardDocument
{
    /** @var list<string> */
    public const array VALID_TIMEFRAMES = ['15m', '1h', '3h', '6h', '12h', '24h', '48h', '3d', '7d', '30d'];

    /**
     * @param  list<ScaleDef>  $scales
     * @param  list<PanelDef>  $panels
     */
    public function __construct(
        public string $slug,
        public string $title,
        public int $layoutCols = 3,
        public string $defaultTimeframe = '3h',
        public int $refreshSeconds = 60,
        public string $theme = 'dark',
        public bool $carouselEnabled = false,
        public int $carouselIntervalSeconds = 60,
        public array $scales = [],
        public array $panels = [],
    ) {}

    /**
     * @return list<ScaleDef>
     */
    public static function defaultScales(): array
    {
        return [
            ScaleDef::cleanDefault(),
            ScaleDef::classicDefault(),
        ];
    }

    public function findScale(string $name): ScaleDef
    {
        foreach ($this->scales as $scale) {
            if ($scale->name === $name) {
                return $scale;
            }
        }

        return $name === 'DEFAULT' ? ScaleDef::classicDefault() : ScaleDef::cleanDefault();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $slug = is_string($data['slug'] ?? null) && trim($data['slug']) !== ''
            ? trim($data['slug'])
            : 'noc-dashboard';

        $title = is_string($data['title'] ?? null) && trim($data['title']) !== ''
            ? trim($data['title'])
            : 'NOC Traffic Display';

        $layoutCols = max(1, min(4, (int) ($data['layoutCols'] ?? 3)));

        $tf = is_string($data['defaultTimeframe'] ?? null) ? $data['defaultTimeframe'] : '3h';
        if (! in_array($tf, self::VALID_TIMEFRAMES, true)) {
            $tf = '3h';
        }

        $refreshSeconds = max(15, min(3600, (int) ($data['refreshSeconds'] ?? 60)));
        $theme = ($data['theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
        $carouselEnabled = (bool) ($data['carouselEnabled'] ?? false);
        $carouselIntervalSeconds = max(15, min(3600, (int) ($data['carouselIntervalSeconds'] ?? 60)));

        $scales = [];
        if (is_array($data['scales'] ?? null)) {
            foreach ($data['scales'] as $scale) {
                if (is_array($scale)) {
                    $scales[] = ScaleDef::fromArray($scale);
                }
            }
        }
        if ($scales === []) {
            $scales = self::defaultScales();
        }

        $panels = [];
        if (is_array($data['panels'] ?? null)) {
            foreach ($data['panels'] as $panel) {
                if (is_array($panel)) {
                    $panels[] = PanelDef::fromArray($panel);
                }
            }
        }

        return new self(
            slug: $slug,
            title: $title,
            layoutCols: $layoutCols,
            defaultTimeframe: $tf,
            refreshSeconds: $refreshSeconds,
            theme: $theme,
            carouselEnabled: $carouselEnabled,
            carouselIntervalSeconds: $carouselIntervalSeconds,
            scales: $scales,
            panels: $panels,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'plugin' => 'badrush/librenms-grapher',
            'slug' => $this->slug,
            'title' => $this->title,
            'layoutCols' => $this->layoutCols,
            'defaultTimeframe' => $this->defaultTimeframe,
            'refreshSeconds' => $this->refreshSeconds,
            'theme' => $this->theme,
            'carouselEnabled' => $this->carouselEnabled,
            'carouselIntervalSeconds' => $this->carouselIntervalSeconds,
            'scales' => array_map(static fn (ScaleDef $s): array => $s->toArray(), $this->scales),
            'panels' => array_map(static fn (PanelDef $p): array => $p->toArray(), $this->panels),
        ];
    }
}
