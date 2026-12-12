<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Controllers;

use App\Models\Port;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Provides permission-filtered LibreNMS Port lookup for the Visual Web Builder.
 */
final class LookupController extends Controller
{
    public function __construct(
        private readonly GrapherDashboardPolicy $policy,
    ) {}

    public function ports(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->create($user), 403);

        $q = trim($request->string('q')->toString());
        $deviceId = $request->query('device_id');
        $limit = max(1, min(60, $request->integer('limit', 30)));

        if (class_exists(Port::class)) {
            $portClass = Port::class;
            $query = $portClass::query()->with('device');
            $model = $query->getModel();
            if (is_object($model) && method_exists($model, 'scopeHasAccess')) {
                $query->hasAccess($user);
            }
            if (is_numeric($deviceId)) {
                $query->where('ports.device_id', (int) $deviceId);
            }
            if ($q !== '') {
                $like = '%'.$q.'%';
                $query->where(static function ($sub) use ($like): void {
                    $sub->where('ifName', 'like', $like)
                        ->orWhere('ifDescr', 'like', $like)
                        ->orWhere('ifAlias', 'like', $like)
                        ->orWhereHas('device', static function ($dq) use ($like): void {
                            $dq->where('hostname', 'like', $like)->orWhere('display', 'like', $like);
                        });
                });
            }

            $items = $query->orderBy('port_id')->limit($limit)->get()->map(static fn ($p): array => [
                'port_id' => (int) $p->port_id,
                'device_id' => (int) $p->device_id,
                'hostname' => is_object($p->device) ? (string) ($p->device->hostname ?? '') : '',
                'ifName' => (string) ($p->ifName ?: $p->ifDescr),
                'ifAlias' => (string) ($p->ifAlias ?? ''),
                'ifSpeed' => (float) ($p->ifSpeed ?? 0),
                'ifOperStatus' => is_object($p->ifOperStatus) && isset($p->ifOperStatus->value)
                    ? (string) $p->ifOperStatus->value
                    : (string) ($p->ifOperStatus ?? 'up'),
            ])->values()->all();

            return response()->json(['ports' => $items]);
        }

        $query = DB::table('ports')
            ->leftJoin('devices', 'devices.device_id', '=', 'ports.device_id')
            ->select([
                'ports.port_id',
                'ports.device_id',
                'devices.hostname',
                'ports.ifName',
                'ports.ifDescr',
                'ports.ifAlias',
                'ports.ifSpeed',
                'ports.ifOperStatus',
            ]);

        if (is_numeric($deviceId)) {
            $query->where('ports.device_id', (int) $deviceId);
        }
        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(static function ($sub) use ($like): void {
                $sub->where('ports.ifName', 'like', $like)
                    ->orWhere('ports.ifDescr', 'like', $like)
                    ->orWhere('ports.ifAlias', 'like', $like)
                    ->orWhere('devices.hostname', 'like', $like);
            });
        }

        $items = $query->orderBy('ports.port_id')->limit($limit)->get()->map(static fn (object $p): array => [
            'port_id' => (int) $p->port_id,
            'device_id' => (int) $p->device_id,
            'hostname' => (string) ($p->hostname ?? ''),
            'ifName' => (string) ($p->ifName ?: ($p->ifDescr ?? '')),
            'ifAlias' => (string) ($p->ifAlias ?? ''),
            'ifSpeed' => (float) ($p->ifSpeed ?? 0),
            'ifOperStatus' => (string) ($p->ifOperStatus ?? 'up'),
        ])->values()->all();

        return response()->json(['ports' => $items]);
    }
}
