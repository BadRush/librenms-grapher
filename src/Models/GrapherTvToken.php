<?php

declare(strict_types=1);

namespace BadRush\Grapher\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $token_hash
 * @property array<int, int> $dashboard_ids_json
 * @property bool $enabled
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GrapherTvToken extends Model
{
    protected $table = 'grapher_tv_tokens';

    protected $fillable = [
        'name',
        'token_hash',
        'dashboard_ids_json',
        'enabled',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dashboard_ids_json' => 'array',
            'enabled' => 'boolean',
            'created_by' => 'integer',
        ];
    }

    public function allowsDashboard(int $dashboardId): bool
    {
        return in_array($dashboardId, $this->dashboard_ids_json, true);
    }

    /**
     * @return list<int>
     */
    public function allowedDashboardIds(): array
    {
        return array_values(array_unique(array_filter(
            $this->dashboard_ids_json,
            static fn (int $id): bool => $id > 0,
        )));
    }
}
