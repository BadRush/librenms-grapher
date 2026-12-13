<?php

declare(strict_types=1);

namespace BadRush\Grapher\Models;

use BadRush\Grapher\Document\CapacityDef;
use BadRush\Grapher\Document\PanelDef;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $dashboard_id
 * @property int $position
 * @property int $col_span
 * @property string $title
 * @property string $panel_type
 * @property string $overlay_metric
 * @property array<int, int> $port_ids_json
 * @property string $capacity_source
 * @property float|null $capacity_bps
 * @property string $scale_name
 * @property string $y_axis_mode
 * @property bool $show_95th
 * @property int|null $icon_asset_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read GrapherDashboard $dashboard
 */
class GrapherPanel extends Model
{
    protected $table = 'grapher_panels';

    protected $fillable = [
        'dashboard_id',
        'position',
        'col_span',
        'title',
        'panel_type',
        'overlay_metric',
        'port_ids_json',
        'capacity_source',
        'capacity_bps',
        'scale_name',
        'y_axis_mode',
        'show_95th',
        'icon_asset_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dashboard_id' => 'integer',
            'position' => 'integer',
            'col_span' => 'integer',
            'port_ids_json' => 'array',
            'capacity_bps' => 'float',
            'show_95th' => 'boolean',
            'icon_asset_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<GrapherDashboard, $this>
     */
    public function dashboard(): BelongsTo
    {
        return $this->belongsTo(GrapherDashboard::class, 'dashboard_id');
    }

    public function toPanelDef(): PanelDef
    {
        $portIds = [];
        foreach ($this->port_ids_json as $pid) {
            if ($pid > 0) {
                $portIds[] = $pid;
            }
        }

        $capacity = new CapacityDef(
            source: $this->capacity_source === CapacityDef::SOURCE_MANUAL
                ? CapacityDef::SOURCE_MANUAL
                : CapacityDef::SOURCE_IFSPEED,
            bps: ($this->capacity_bps !== null && $this->capacity_bps > 0)
                ? (float) $this->capacity_bps
                : 1_000_000_000.0,
        );

        return new PanelDef(
            title: $this->title,
            type: $this->panel_type,
            portIds: array_values(array_unique($portIds)),
            overlayMetric: $this->overlay_metric,
            capacity: $capacity,
            scaleName: $this->scale_name !== '' ? $this->scale_name : 'Clean',
            yAxisMode: $this->y_axis_mode,
            show95th: (bool) $this->show_95th,
            colSpan: max(1, min(4, (int) $this->col_span)),
            id: $this->id,
            iconAssetId: $this->icon_asset_id !== null && $this->icon_asset_id > 0 ? (int) $this->icon_asset_id : null,
        );
    }
}
