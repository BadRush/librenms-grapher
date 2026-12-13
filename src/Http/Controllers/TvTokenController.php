<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Controllers;

use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Models\GrapherTvToken;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class TvTokenController extends Controller
{
    public function __construct(
        private readonly GrapherDashboardPolicy $policy,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->canEdit($user), 403);

        /** @var Collection<int, GrapherTvToken> $tokens */
        $tokens = GrapherTvToken::query()->orderBy('name')->get();

        $items = $tokens->map(static fn (GrapherTvToken $t): array => [
            'id' => $t->id,
            'name' => $t->name,
            'dashboardIds' => $t->allowedDashboardIds(),
            'enabled' => (bool) $t->enabled,
            'createdAt' => $t->created_at?->toIso8601String(),
        ])->values()->all();

        return response()->json(['tokens' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->canEdit($user), 403);

        $name = trim($request->string('name')->toString());
        if ($name === '') {
            return response()->json(['message' => 'Token name is required.'], 422);
        }

        $rawIds = $request->input('dashboardIds', []);
        if (! is_array($rawIds) || $rawIds === []) {
            return response()->json(['message' => 'At least one dashboard ID is required.'], 422);
        }

        $requestedIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => is_numeric($v) ? (int) $v : 0, $rawIds),
            static fn (int $id): bool => $id > 0,
        )));

        /** @var Collection<int, GrapherDashboard> $validDashboards */
        $validDashboards = GrapherDashboard::query()
            ->whereIn('id', $requestedIds)
            ->orderBy('title')
            ->get();

        if ($validDashboards->isEmpty()) {
            return response()->json(['message' => 'No valid dashboards found for playlist token.'], 422);
        }

        $validIds = $validDashboards->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $plainToken = 'lgp_'.bin2hex(random_bytes(20));

        $model = new GrapherTvToken([
            'name' => substr($name, 0, 120),
            'token_hash' => hash('sha256', $plainToken),
            'dashboard_ids_json' => $validIds,
            'enabled' => true,
            'created_by' => LibreNmsBridge::userId($user),
        ]);
        $model->save();

        /** @var GrapherDashboard $first */
        $first = $validDashboards->first();

        return response()->json([
            'token' => $plainToken,
            'tvUrl' => route('grapher.tv', $first).'?token='.$plainToken,
            'item' => [
                'id' => $model->id,
                'name' => $model->name,
                'dashboardIds' => $validIds,
                'enabled' => true,
                'createdAt' => $model->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function destroy(Request $request, GrapherTvToken $tvToken): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->canEdit($user), 403);

        $tvToken->delete();

        return response()->json(['deleted' => true]);
    }
}
