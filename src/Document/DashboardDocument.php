<?php

declare(strict_types=1);

namespace BadRush\Grapher\Document;

use BadRush\Grapher\Support\GraphPalette;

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
        public string $colorPalette = GraphPalette::DEFAULT_PALETTE,
        public ?string $customInColor = null,
        public ?string $customOutColor = null,
        public string $graphStyle = GraphPalette::DEFAULT_STYLE,
        public string $curveMode = GraphPalette::DEFAULT_CURVE,
        public string $lineWidth = GraphPalette::DEFAULT_LINE_WIDTH,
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

        $colorPalette = GraphPalette::normalizePalette(is_string($data['colorPalette'] ?? null) ? $data['colorPalette'] : null);
        $customInColor = GraphPalette::sanitizeHex(is_string($data['customInColor'] ?? null) ? $data['customInColor'] : null);
        $customOutColor = GraphPalette::sanitizeHex(is_string($data['customOutColor'] ?? null) ? $data['customOutColor'] : null);
        $graphStyle = GraphPalette::normalizeStyle(is_string($data['graphStyle'] ?? null) ? $data['graphStyle'] : null);
        $curveMode = GraphPalette::normalizeCurve(is_string($data['curveMode'] ?? null) ? $data['curveMode'] : null);
        $lineWidth = GraphPalette::normalizeLineWidth(is_string($data['lineWidth'] ?? null) ? $data['lineWidth'] : null);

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
            colorPalette: $colorPalette,
            customInColor: $customInColor,
            customOutColor: $customOutColor,
            graphStyle: $graphStyle,
            curveMode: $curveMode,
            lineWidth: $lineWidth,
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
            'colorPalette' => $this->colorPalette,
            'customInColor' => $this->customInColor,
            'customOutColor' => $this->customOutColor,
            'graphStyle' => $this->graphStyle,
            'curveMode' => $this->curveMode,
            'lineWidth' => $this->lineWidth,
            'carouselEnabled' => $this->carouselEnabled,
            'carouselIntervalSeconds' => $this->carouselIntervalSeconds,
            'scales' => array_map(static fn (ScaleDef $s): array => $s->toArray(), $this->scales),
            'panels' => array_map(static fn (PanelDef $p): array => $p->toArray(), $this->panels),
        ];
    }
}
