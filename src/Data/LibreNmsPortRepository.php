<?php

declare(strict_types=1);

namespace BadRush\Grapher\Data;

use App\Models\Port;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Reads live port metadata and rates from LibreNMS `ports` and `devices` tables.
 */
final class LibreNmsPortRepository implements PortRepositoryInterface
{
    public function findById(int $portId): ?PortSnapshot
    {
        if (class_exists(Port::class)) {
            $port = Port::query()->with('device')->find($portId);
            if (! $port instanceof Model) {
                return null;
            }

            $speed = (float) ($port->getAttribute('ifSpeed') ?? 0.0);
            if (method_exists($port, 'getSpeeds')) {
                [$sOut, $sIn] = $port->getSpeeds();
                $speed = max((float) $sIn, (float) $sOut, $speed);
            }

            $operStatus = $port->getAttribute('ifOperStatus');
            $isOperUp = is_object($operStatus) && isset($operStatus->value)
                ? strtolower((string) $operStatus->value) === 'up'
                : strtolower((string) $operStatus) === 'up';

            $device = $port->getRelationValue('device');
            $isDeviceUp = ! $device instanceof Model ? true : (bool) ($device->getAttribute('status') ?? true);
            $hostname = $device instanceof Model ? (string) ($device->getAttribute('hostname') ?? '') : '';

            $ifName = $port->getAttribute('ifName');
            $ifDescr = $port->getAttribute('ifDescr');
            $label = method_exists($port, 'getLabel')
                ? (string) $port->getLabel()
                : (string) ($ifName ?: $ifDescr ?: ('Port #'.$portId));

            $pollTime = $port->getAttribute('poll_time');

            return new PortSnapshot(
                portId: (int) $port->getAttribute('port_id'),
                deviceId: (int) $port->getAttribute('device_id'),
                hostname: $hostname,
                label: $label,
                ifAlias: (string) ($port->getAttribute('ifAlias') ?? ''),
                inOctetsRate: (float) ($port->getAttribute('ifInOctets_rate') ?? 0.0),
                outOctetsRate: (float) ($port->getAttribute('ifOutOctets_rate') ?? 0.0),
                speedBps: $speed,
                isOperUp: $isOperUp,
                isDeviceUp: $isDeviceUp,
                pollTime: is_numeric($pollTime) ? (int) $pollTime : null,
            );
        }

        $row = DB::table('ports')
            ->leftJoin('devices', 'devices.device_id', '=', 'ports.device_id')
            ->where('ports.port_id', $portId)
            ->select([
                'ports.port_id',
                'ports.device_id',
                'ports.ifName',
                'ports.ifDescr',
                'ports.ifAlias',
                'ports.ifInOctets_rate',
                'ports.ifOutOctets_rate',
                'ports.ifSpeed',
                'ports.ifOperStatus',
                'ports.poll_time',
                'devices.status as device_status',
                'devices.hostname as device_hostname',
            ])
            ->first();

        if ($row === null) {
            return null;
        }

        $name = (string) ($row->ifName ?: ($row->ifDescr ?: ('Port #'.$portId)));
        $hostname = is_string($row->device_hostname ?? null) ? $row->device_hostname : '';

        return new PortSnapshot(
            portId: (int) $row->port_id,
            deviceId: (int) $row->device_id,
            hostname: $hostname,
            label: $hostname !== '' ? $hostname.' · '.$name : $name,
            ifAlias: (string) ($row->ifAlias ?? ''),
            inOctetsRate: (float) ($row->ifInOctets_rate ?? 0.0),
            outOctetsRate: (float) ($row->ifOutOctets_rate ?? 0.0),
            speedBps: (float) ($row->ifSpeed ?? 0.0),
            isOperUp: strtolower((string) ($row->ifOperStatus ?? 'up')) === 'up',
            isDeviceUp: (bool) ($row->device_status ?? 1),
            pollTime: is_numeric($row->poll_time ?? null) ? (int) $row->poll_time : null,
        );
    }

    /**
     * Batch-load all requested ports in a single read-only SELECT query to avoid N+1 load on LibreNMS `ports`/`devices`.
     *
     * @param  list<int>  $portIds
     * @return array<int, PortSnapshot>
     */
    public function findMany(array $portIds): array
    {
        $uniqueIds = array_values(array_unique(array_filter($portIds, static fn (int $id): bool => $id > 0)));
        if ($uniqueIds === []) {
            return [];
        }

        if (class_exists(Port::class)) {
            $portClass = Port::class;
            $models = $portClass::query()->with('device')->whereIn('port_id', $uniqueIds)->get();
            $out = [];
            foreach ($models as $port) {
                if (! $port instanceof Model) {
                    continue;
                }
                $portId = (int) $port->getAttribute('port_id');
                $speed = (float) ($port->getAttribute('ifSpeed') ?? 0.0);
                if (method_exists($port, 'getSpeeds')) {
                    [$sOut, $sIn] = $port->getSpeeds();
                    $speed = max((float) $sIn, (float) $sOut, $speed);
                }
                $operStatus = $port->getAttribute('ifOperStatus');
                $isOperUp = is_object($operStatus) && isset($operStatus->value)
                    ? strtolower((string) $operStatus->value) === 'up'
                    : strtolower((string) $operStatus) === 'up';
                $device = $port->getRelationValue('device');
                $isDeviceUp = ! $device instanceof Model ? true : (bool) ($device->getAttribute('status') ?? true);
                $hostname = $device instanceof Model ? (string) ($device->getAttribute('hostname') ?? '') : '';
                $ifName = $port->getAttribute('ifName');
                $ifDescr = $port->getAttribute('ifDescr');
                $label = method_exists($port, 'getLabel')
                    ? (string) $port->getLabel()
                    : (string) ($ifName ?: $ifDescr ?: ('Port #'.$portId));
                $pollTime = $port->getAttribute('poll_time');

                $out[$portId] = new PortSnapshot(
                    portId: $portId,
                    deviceId: (int) $port->getAttribute('device_id'),
                    hostname: $hostname,
                    label: $label,
                    ifAlias: (string) ($port->getAttribute('ifAlias') ?? ''),
                    inOctetsRate: (float) ($port->getAttribute('ifInOctets_rate') ?? 0.0),
                    outOctetsRate: (float) ($port->getAttribute('ifOutOctets_rate') ?? 0.0),
                    speedBps: $speed,
                    isOperUp: $isOperUp,
                    isDeviceUp: $isDeviceUp,
                    pollTime: is_numeric($pollTime) ? (int) $pollTime : null,
                );
            }

            return $out;
        }

        $rows = DB::table('ports')
            ->leftJoin('devices', 'devices.device_id', '=', 'ports.device_id')
            ->whereIn('ports.port_id', $uniqueIds)
            ->select([
                'ports.port_id',
                'ports.device_id',
                'ports.ifName',
                'ports.ifDescr',
                'ports.ifAlias',
                'ports.ifInOctets_rate',
                'ports.ifOutOctets_rate',
                'ports.ifSpeed',
                'ports.ifOperStatus',
                'ports.poll_time',
                'devices.status as device_status',
                'devices.hostname as device_hostname',
            ])
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $portId = (int) $row->port_id;
            $name = (string) ($row->ifName ?: ($row->ifDescr ?: ('Port #'.$portId)));
            $hostname = is_string($row->device_hostname ?? null) ? $row->device_hostname : '';

            $out[$portId] = new PortSnapshot(
                portId: $portId,
                deviceId: (int) $row->device_id,
                hostname: $hostname,
                label: $hostname !== '' ? $hostname.' · '.$name : $name,
                ifAlias: (string) ($row->ifAlias ?? ''),
                inOctetsRate: (float) ($row->ifInOctets_rate ?? 0.0),
                outOctetsRate: (float) ($row->ifOutOctets_rate ?? 0.0),
                speedBps: (float) ($row->ifSpeed ?? 0.0),
                isOperUp: strtolower((string) ($row->ifOperStatus ?? 'up')) === 'up',
                isDeviceUp: (bool) ($row->device_status ?? 1),
                pollTime: is_numeric($row->poll_time ?? null) ? (int) $row->poll_time : null,
            );
        }

        return $out;
    }
}
