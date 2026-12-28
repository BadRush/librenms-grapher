<?php

declare(strict_types=1);

namespace BadRush\Grapher\Models;

use BadRush\Grapher\Document\DashboardDocument;
use BadRush\Grapher\Document\PanelDef;
use BadRush\Grapher\Document\ScaleDef;
use BadRush\Grapher\Support\GraphPalette;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property int $layout_cols
 * @property string $default_timeframe
 * @property int $refresh_seconds
 * @property string $theme
 * @property string|null $color_palette
 * @property string|null $custom_in_color
 * @property string|null $custom_out_color
 * @property string|null $graph_style
 * @property string|null $curve_mode
 * @property string|null $line_width
 * @property bool $carousel_enabled
 * @property int $carousel_interval_seconds
 * @property bool $tv_token_enabled
 * @property string|null $tv_token_hash
 * @property array<int, array<string, mixed>>|null $scales_json
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, GrapherPanel> $panels
 */
class GrapherDashboard extends Model
{
    protected $table = 'grapher_dashboards';

    protected $fillable = [
        'slug',
        'title',
        'layout_cols',
        'default_timeframe',
        'refresh_seconds',
        'theme',
        'color_palette',
        'custom_in_color',
        'custom_out_color',
        'graph_style',
        'curve_mode',
        'line_width',
        'carousel_enabled',
        'carousel_interval_seconds',
        'tv_token_enabled',
        'tv_token_hash',
        'scales_json',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout_cols' => 'integer',
            'refresh_seconds' => 'integer',
            'carousel_enabled' => 'boolean',
            'carousel_interval_seconds' => 'integer',
            'tv_token_enabled' => 'boolean',
            'scales_json' => 'array',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return HasMany<GrapherPanel, $this>
     */
    public function panels(): HasMany
    {
        return $this->hasMany(GrapherPanel::class, 'dashboard_id');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function toDocument(): DashboardDocument
    {
        $scales = [];
        if ($this->scales_json !== null) {
            foreach ($this->scales_json as $scaleData) {
                $scales[] = ScaleDef::fromArray($scaleData);
            }
        }
        if ($scales === []) {
            $scales = DashboardDocument::defaultScales();
        }

        /** @var Collection<int, GrapherPanel> $panelModels */
        $panelModels = $this->relationLoaded('panels')
            ? $this->panels
            : $this->panels()->orderBy('position')->get();

        $panels = [];
        foreach ($panelModels as $panel) {
            $panels[] = $panel->toPanelDef();
        }

        $rawPalette = $this->getAttribute('color_palette');
        $rawCustomIn = $this->getAttribute('custom_in_color');
        $rawCustomOut = $this->getAttribute('custom_out_color');
        $rawStyle = $this->getAttribute('graph_style');
        $rawCurve = $this->getAttribute('curve_mode');
        $rawWidth = $this->getAttribute('line_width');

        return new DashboardDocument(
            slug: $this->slug,
            title: $this->title,
            layoutCols: max(1, min(4, (int) $this->layout_cols)),
            defaultTimeframe: in_array($this->default_timeframe, DashboardDocument::VALID_TIMEFRAMES, true)
                ? $this->default_timeframe
                : '3h',
            refreshSeconds: max(15, min(3600, (int) $this->refresh_seconds)),
            theme: $this->theme === 'light' ? 'light' : 'dark',
            carouselEnabled: (bool) $this->carousel_enabled,
            carouselIntervalSeconds: max(15, min(3600, (int) $this->carousel_interval_seconds)),
            scales: $scales,
            panels: $panels,
            colorPalette: GraphPalette::normalizePalette(is_string($rawPalette) ? $rawPalette : null),
            customInColor: GraphPalette::sanitizeHex(is_string($rawCustomIn) ? $rawCustomIn : null),
            customOutColor: GraphPalette::sanitizeHex(is_string($rawCustomOut) ? $rawCustomOut : null),
            graphStyle: GraphPalette::normalizeStyle(is_string($rawStyle) ? $rawStyle : null),
            curveMode: GraphPalette::normalizeCurve(is_string($rawCurve) ? $rawCurve : null),
            lineWidth: GraphPalette::normalizeLineWidth(is_string($rawWidth) ? $rawWidth : null),
        );
    }

    public function syncFromDocument(DashboardDocument $doc): void
    {
        $attrs = [
            'slug' => $doc->slug !== '' ? $doc->slug : $this->slug,
            'title' => $doc->title,
            'layout_cols' => $doc->layoutCols,
            'default_timeframe' => $doc->defaultTimeframe,
            'refresh_seconds' => $doc->refreshSeconds,
            'theme' => $doc->theme,
            'carousel_enabled' => $doc->carouselEnabled,
            'carousel_interval_seconds' => $doc->carouselIntervalSeconds,
            'scales_json' => array_map(static fn (ScaleDef $s): array => $s->toArray(), $doc->scales),
        ];

        if (Schema::hasColumn($this->getTable(), 'color_palette')) {
            $attrs['color_palette'] = $doc->colorPalette;
            $attrs['custom_in_color'] = $doc->customInColor;
            $attrs['custom_out_color'] = $doc->customOutColor;
        }
        if (Schema::hasColumn($this->getTable(), 'graph_style')) {
            $attrs['graph_style'] = $doc->graphStyle;
            $attrs['curve_mode'] = $doc->curveMode;
            $attrs['line_width'] = $doc->lineWidth;
        }

        $this->fill($attrs);
        $this->save();

        $this->panels()->delete();
        foreach ($doc->panels as $position => $panel) {
            $this->panels()->create([
                'position' => $position,
                'col_span' => $panel->colSpan,
                'title' => $panel->title,
                'panel_type' => $panel->type,
                'overlay_metric' => $panel->overlayMetric,
                'port_ids_json' => $panel->portIds,
                'capacity_source' => $panel->capacity->source,
                'capacity_bps' => $panel->capacity->source === 'manual' ? $panel->capacity->bps : null,
                'scale_name' => $panel->scaleName,
                'y_axis_mode' => $panel->yAxisMode,
                'show_95th' => $panel->show95th,
                'icon_asset_id' => $panel->iconAssetId,
            ]);
        }
        $this->unsetRelation('panels');
    }

    /**
     * @return list<PanelDef>
     */
    public function panelDefs(): array
    {
        return $this->toDocument()->panels;
    }
}
