<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Controllers;

use BadRush\Grapher\Document\DashboardDocument;
use BadRush\Grapher\Document\DocumentValidator;
use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use BadRush\Grapher\Support\AssetManifest;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly GrapherDashboardPolicy $policy,
        private readonly DocumentValidator $validator,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->viewAny($user), 403);

        /** @var GrapherDashboard|null $first */
        $first = GrapherDashboard::query()->orderBy('title')->first();

        return $this->renderBuilder($user, $first);
    }

    public function edit(Request $request, GrapherDashboard $dashboard): View
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->update($user, $dashboard), 403);

        return $this->renderBuilder($user, $dashboard);
    }

    public function apiIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->viewAny($user), 403);

        /** @var Collection<int, GrapherDashboard> $all */
        $all = GrapherDashboard::query()
            ->with(['panels' => static fn ($q) => $q->orderBy('position')])
            ->orderBy('title')
            ->get();

        $dashboards = $all
            ->filter(fn (GrapherDashboard $d): bool => $this->policy->view($user, $d))
            ->map(static fn (GrapherDashboard $d): array => self::serializeDashboard($d))
            ->values()
            ->all();

        return response()->json(['dashboards' => $dashboards]);
    }

    public function apiShow(Request $request, GrapherDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->view($user, $dashboard), 403);

        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);

        return response()->json(['dashboard' => self::serializeDashboard($dashboard)]);
    }

    public function apiStore(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->create($user), 403);

        /** @var array<string, mixed> $payload */
        $payload = $request->all();
        $errors = $this->validator->validate($payload);
        if ($errors !== []) {
            return response()->json(['message' => $errors[0], 'errors' => $errors], 422);
        }

        $doc = DashboardDocument::fromArray($payload);
        $rawSlug = is_string($payload['slug'] ?? null) ? trim($payload['slug']) : '';
        $slugSeed = ($rawSlug === '' || $rawSlug === 'new-noc-display') ? $doc->title : $rawSlug;
        $slug = $this->uniqueSlug($slugSeed);

        $dashboard = DB::transaction(function () use ($doc, $slug, $user): GrapherDashboard {
            $model = new GrapherDashboard([
                'slug' => $slug,
                'title' => $doc->title,
                'layout_cols' => $doc->layoutCols,
                'default_timeframe' => $doc->defaultTimeframe,
                'refresh_seconds' => $doc->refreshSeconds,
                'theme' => $doc->theme,
                'carousel_enabled' => $doc->carouselEnabled,
                'carousel_interval_seconds' => $doc->carouselIntervalSeconds,
                'tv_token_enabled' => false,
                'scales_json' => array_map(static fn ($s): array => $s->toArray(), $doc->scales),
                'created_by' => LibreNmsBridge::userId($user),
            ]);
            $model->save();

            $model->syncFromDocument(new DashboardDocument(
                slug: $slug,
                title: $doc->title,
                layoutCols: $doc->layoutCols,
                defaultTimeframe: $doc->defaultTimeframe,
                refreshSeconds: $doc->refreshSeconds,
                theme: $doc->theme,
                carouselEnabled: $doc->carouselEnabled,
                carouselIntervalSeconds: $doc->carouselIntervalSeconds,
                scales: $doc->scales,
                panels: $doc->panels,
                colorPalette: $doc->colorPalette,
                customInColor: $doc->customInColor,
                customOutColor: $doc->customOutColor,
                graphStyle: $doc->graphStyle,
                curveMode: $doc->curveMode,
                lineWidth: $doc->lineWidth,
            ));

            return $model;
        });

        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);

        return response()->json(['dashboard' => self::serializeDashboard($dashboard)], 201);
    }

    public function apiUpdate(Request $request, GrapherDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->update($user, $dashboard), 403);

        /** @var array<string, mixed> $payload */
        $payload = $request->all();
        $rawSlug = is_string($payload['slug'] ?? null) ? trim($payload['slug']) : '';
        $targetSlug = ($rawSlug !== '' && $rawSlug !== 'new-noc-display')
            ? $this->uniqueSlug($rawSlug, $dashboard->id)
            : $dashboard->slug;
        $payload['slug'] = $targetSlug;
        $errors = $this->validator->validate($payload);
        if ($errors !== []) {
            return response()->json(['message' => $errors[0], 'errors' => $errors], 422);
        }

        $doc = DashboardDocument::fromArray($payload);

        DB::transaction(static function () use ($dashboard, $doc): void {
            $dashboard->syncFromDocument($doc);
        });

        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);

        return response()->json(['dashboard' => self::serializeDashboard($dashboard)]);
    }

    public function apiDestroy(Request $request, GrapherDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->delete($user, $dashboard), 403);

        $dashboard->delete();

        return response()->json(['deleted' => true]);
    }

    public function apiDuplicate(Request $request, GrapherDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->create($user), 403);

        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);
        $doc = $dashboard->toDocument();
        $newTitle = $doc->title.' (Copy)';
        $newSlug = $this->uniqueSlug($doc->slug.'-copy');

        $copy = DB::transaction(static function () use ($doc, $newTitle, $newSlug, $user): GrapherDashboard {
            $model = new GrapherDashboard([
                'slug' => $newSlug,
                'title' => $newTitle,
                'layout_cols' => $doc->layoutCols,
                'default_timeframe' => $doc->defaultTimeframe,
                'refresh_seconds' => $doc->refreshSeconds,
                'theme' => $doc->theme,
                'carousel_enabled' => $doc->carouselEnabled,
                'carousel_interval_seconds' => $doc->carouselIntervalSeconds,
                'tv_token_enabled' => false,
                'created_by' => LibreNmsBridge::userId($user),
            ]);
            $model->save();

            $model->syncFromDocument(new DashboardDocument(
                slug: $newSlug,
                title: $newTitle,
                layoutCols: $doc->layoutCols,
                defaultTimeframe: $doc->defaultTimeframe,
                refreshSeconds: $doc->refreshSeconds,
                theme: $doc->theme,
                carouselEnabled: $doc->carouselEnabled,
                carouselIntervalSeconds: $doc->carouselIntervalSeconds,
                scales: $doc->scales,
                panels: $doc->panels,
                colorPalette: $doc->colorPalette,
                customInColor: $doc->customInColor,
                customOutColor: $doc->customOutColor,
                graphStyle: $doc->graphStyle,
                curveMode: $doc->curveMode,
                lineWidth: $doc->lineWidth,
            ));

            return $model;
        });

        $copy->load(['panels' => static fn ($q) => $q->orderBy('position')]);

        return response()->json(['dashboard' => self::serializeDashboard($copy)], 201);
    }

    public function apiExport(Request $request, GrapherDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->view($user, $dashboard), 403);

        $dashboard->load(['panels' => static fn ($q) => $q->orderBy('position')]);

        return response()->json($dashboard->toDocument()->toArray());
    }

    public function apiImportJson(Request $request): JsonResponse
    {
        return $this->apiStore($request);
    }

    public function apiRotateToken(Request $request, GrapherDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->update($user, $dashboard), 403);

        $plainToken = 'lg_'.bin2hex(random_bytes(20));
        $dashboard->update([
            'tv_token_enabled' => true,
            'tv_token_hash' => hash('sha256', $plainToken),
        ]);

        return response()->json([
            'tvTokenEnabled' => true,
            'token' => $plainToken,
            'tvUrl' => route('grapher.tv', $dashboard).'?token='.$plainToken,
        ]);
    }

    public function apiRevokeToken(Request $request, GrapherDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->update($user, $dashboard), 403);

        $dashboard->update([
            'tv_token_enabled' => false,
            'tv_token_hash' => null,
        ]);

        return response()->json([
            'tvTokenEnabled' => false,
            'tvUrl' => route('grapher.tv', $dashboard),
        ]);
    }

    private function renderBuilder(Authenticatable $user, ?GrapherDashboard $active): View
    {
        /** @var Collection<int, GrapherDashboard> $all */
        $all = GrapherDashboard::query()
            ->with(['panels' => static fn ($q) => $q->orderBy('position')])
            ->orderBy('title')
            ->get();

        $dashboards = $all
            ->filter(fn (GrapherDashboard $d): bool => $this->policy->view($user, $d))
            ->map(static fn (GrapherDashboard $d): array => self::serializeDashboard($d))
            ->values()
            ->all();

        return view('grapher::builder', [
            'title' => __('grapher::grapher.builder_title'),
            'assets' => AssetManifest::entry('builder'),
            'bootstrap' => [
                'activeSlug' => $active?->slug,
                'canEdit' => $this->policy->canEdit($user),
                'timezone' => LibreNmsBridge::timezone(),
                'dashboards' => $dashboards,
                'defaultScales' => array_map(
                    static fn ($s): array => $s->toArray(),
                    DashboardDocument::defaultScales()
                ),
                'routes' => [
                    'apiBase' => '/grapher/api',
                    'tvBase' => '/grapher/tv',
                ],
            ],
        ]);
    }

    private function uniqueSlug(string $seed, ?int $ignoreDashboardId = null): string
    {
        $base = Str::slug($seed);
        if ($base === '') {
            $base = 'noc-dashboard';
        }
        $base = substr($base, 0, 100);
        $candidate = $base;
        $counter = 2;

        while (GrapherDashboard::query()
            ->where('slug', $candidate)
            ->when($ignoreDashboardId !== null, static fn ($q) => $q->where('id', '!=', $ignoreDashboardId))
            ->exists()) {
            $candidate = $base.'-'.$counter;
            $counter++;
        }

        return $candidate;
    }

    /**
     * @return array<string, mixed>
     */
    public static function serializeDashboard(GrapherDashboard $dashboard): array
    {
        $doc = $dashboard->toDocument()->toArray();
        $doc['id'] = $dashboard->id;
        $doc['tvTokenEnabled'] = (bool) $dashboard->tv_token_enabled;
        $doc['tvUrl'] = route('grapher.tv', $dashboard);

        return $doc;
    }
}
