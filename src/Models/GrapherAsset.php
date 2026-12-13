<?php

declare(strict_types=1);

namespace BadRush\Grapher\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $kind
 * @property string $original_name
 * @property string $disk_path
 * @property string $mime
 * @property string $sha256
 * @property int $width
 * @property int $height
 * @property int $size_bytes
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GrapherAsset extends Model
{
    public const string KIND_VENDOR = 'vendor';

    /** @var list<string> */
    public const array ALLOWED_KINDS = [
        self::KIND_VENDOR,
    ];

    protected $table = 'grapher_assets';

    protected $fillable = [
        'kind',
        'original_name',
        'disk_path',
        'mime',
        'sha256',
        'width',
        'height',
        'size_bytes',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'size_bytes' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
