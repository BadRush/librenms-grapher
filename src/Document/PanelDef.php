<?php

declare(strict_types=1);

namespace BadRush\Grapher\Document;

final readonly class PanelDef
{
    public const string TYPE_SINGLE = 'single';

    public const string TYPE_AGGREGATE = 'aggregate';

    public const string TYPE_OVERLAY = 'overlay';

    public const string METRIC_IN = 'in';

    public const string METRIC_OUT = 'out';

    public const string METRIC_TOTAL = 'total';

    public const string METRIC_BOTH = 'both';

    public const string YAXIS_AUTO = 'auto';

    public const string YAXIS_CAPACITY = 'capacity';

    /**
     * @param  list<int>  $portIds
     */
    public function __construct(
        public string $title,
        public string $type = self::TYPE_SINGLE,
        public array $portIds = [],
        public string $overlayMetric = self::METRIC_IN,
        public CapacityDef $capacity = new CapacityDef,
        public string $scaleName = 'Clean',
        public string $yAxisMode = self::YAXIS_AUTO,
        public bool $show95th = false,
        public int $colSpan = 1,
        public ?int $id = null,
        public ?int $iconAssetId = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $title = is_string($data['title'] ?? null) && trim($data['title']) !== ''
            ? trim($data['title'])
            : 'Untitled Panel';

        $type = is_string($data['type'] ?? null) ? $data['type'] : self::TYPE_SINGLE;
        if (! in_array($type, [self::TYPE_SINGLE, self::TYPE_AGGREGATE, self::TYPE_OVERLAY], true)) {
            $type = self::TYPE_SINGLE;
        }

        $overlayMetric = is_string($data['overlayMetric'] ?? null) ? $data['overlayMetric'] : self::METRIC_IN;
        if (! in_array($overlayMetric, [self::METRIC_IN, self::METRIC_OUT, self::METRIC_TOTAL, self::METRIC_BOTH], true)) {
            $overlayMetric = self::METRIC_IN;
        }

        $portIds = [];
        if (is_array($data['portIds'] ?? null)) {
            foreach ($data['portIds'] as $pid) {
                if (is_numeric($pid) && (int) $pid > 0) {
                    $portIds[] = (int) $pid;
                }
            }
        }
        $portIds = array_values(array_unique($portIds));

        $capData = is_array($data['capacity'] ?? null) ? $data['capacity'] : null;
        $capacity = CapacityDef::fromArray($capData);

        $scaleName = is_string($data['scaleName'] ?? null) && trim($data['scaleName']) !== ''
            ? trim($data['scaleName'])
            : 'Clean';

        $yAxisMode = is_string($data['yAxisMode'] ?? null) ? $data['yAxisMode'] : self::YAXIS_AUTO;
        if (! in_array($yAxisMode, [self::YAXIS_AUTO, self::YAXIS_CAPACITY], true)) {
            $yAxisMode = self::YAXIS_AUTO;
        }

        $show95th = (bool) ($data['show95th'] ?? false);
        $colSpan = max(1, min(4, (int) ($data['colSpan'] ?? 1)));
        $id = is_numeric($data['id'] ?? null) ? (int) $data['id'] : null;
        $iconAssetId = is_numeric($data['iconAssetId'] ?? null) && (int) $data['iconAssetId'] > 0
            ? (int) $data['iconAssetId']
            : null;

        return new self(
            title: $title,
            type: $type,
            portIds: $portIds,
            overlayMetric: $overlayMetric,
            capacity: $capacity,
            scaleName: $scaleName,
            yAxisMode: $yAxisMode,
            show95th: $show95th,
            colSpan: $colSpan,
            id: $id,
            iconAssetId: $iconAssetId,
        );
    }

    /**
     * @return array{
     *     id: int|null,
     *     title: string,
     *     type: string,
     *     portIds: list<int>,
     *     overlayMetric: string,
     *     capacity: array{source: string, bps: float, inBps: float, outBps: float},
     *     scaleName: string,
     *     yAxisMode: string,
     *     show95th: bool,
     *     colSpan: int,
     *     iconAssetId: int|null
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type,
            'portIds' => $this->portIds,
            'overlayMetric' => $this->overlayMetric,
            'capacity' => $this->capacity->toArray(),
            'scaleName' => $this->scaleName,
            'yAxisMode' => $this->yAxisMode,
            'show95th' => $this->show95th,
            'colSpan' => $this->colSpan,
            'iconAssetId' => $this->iconAssetId,
        ];
    }
}
