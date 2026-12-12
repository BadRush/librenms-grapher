<?php

declare(strict_types=1);

namespace BadRush\Grapher\Data;

interface PortRepositoryInterface
{
    public function findById(int $portId): ?PortSnapshot;

    /**
     * @param  list<int>  $portIds
     * @return array<int, PortSnapshot> keyed by port_id
     */
    public function findMany(array $portIds): array;
}
