<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Controllers;

use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Native LibreNMS Dashboard Widget (`POST /ajax/dash/grapher-list`).
 * Auto-discovered by LibreNMS `DashboardController::listWidgets()` via route prefix `ajax/dash`.
 */
final class GrapherListWidgetController extends Controller
{
    public const string DEFAULT_TITLE = 'Grapher Dashboards';

    public function __construct(
        private readonly GrapherDashboardPolicy $policy,
    ) {}

    /**
     * Used by LibreNMS `DashboardController::listWidgets()` to label the widget in "Add Widgets".
     */
    public function getTitle(): string
    {
        return self::DEFAULT_TITLE;
    }

    public function __invoke(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof Authenticatable) {
            abort(403);
        }

        $showSettings = (bool) $request->input('settings', false);
        $settings = $this->resolveWidgetSettings($request, $user);

        $rawTitle = trim($settings['title']);
        $title = ($rawTitle !== '' && $rawTitle !== 'widgets.grapher-list.title')
            ? $rawTitle
            : self::DEFAULT_TITLE;

        if ($showSettings) {
            $html = view('grapher::widgets.settings.grapher-list', [
                'id' => $settings['id'],
                'title' => $rawTitle !== 'widgets.grapher-list.title' ? $rawTitle : '',
                'layout' => $settings['layout'],
                'refresh' => $settings['refresh'],
            ])->render();

            return response()->json([
                'status' => 'ok',
                'title' => htmlentities($title),
                'html' => $html,
                'show_settings' => 1,
                'settings' => $settings,
            ]);
        }

        $dashboards = [];
        try {
            /** @var Collection<int, GrapherDashboard> $all */
            $all = GrapherDashboard::query()
                ->withCount('panels')
                ->orderBy('title')
                ->get();

            $dashboards = $all
                ->filter(fn (GrapherDashboard $d): bool => $this->policy->view($user, $d))
                ->map(static fn (GrapherDashboard $d): array => [
                    'slug' => $d->slug,
                    'title' => $d->title,
                    'timeframe' => $d->default_timeframe,
                    'panelCount' => (int) ($d->getAttribute('panels_count') ?? 0),
                    'url' => route('grapher.tv', $d),
                ])
                ->values()
                ->all();
        } catch (Throwable) {
            // Table may not be migrated yet
        }

        $html = view('grapher::widgets.grapher-list', [
            'dashboards' => $dashboards,
            'layout' => $settings['layout'],
            'canEdit' => $this->policy->canEdit($user),
            'manageUrl' => route('grapher.index'),
        ])->render();

        return response()->json([
            'status' => 'ok',
            'title' => htmlentities($title),
            'html' => $html,
            'show_settings' => 0,
            'settings' => $settings,
        ]);
    }

    /**
     * Load persisted LibreNMS `App\Models\UserWidget` settings when running inside LibreNMS,
     * with clean defaults when tested in isolation.
     *
     * @return array{id: int|string, title: string, layout: string, refresh: int}
     */
    private function resolveWidgetSettings(Request $request, Authenticatable $user): array
    {
        $rawId = $request->input('id', 0);
        $widgetId = is_numeric($rawId) ? (int) $rawId : (is_string($rawId) ? $rawId : 0);

        $defaults = [
            'id' => $widgetId,
            'title' => '',
            'layout' => 'list',
            'refresh' => 60,
        ];

        $saved = [];
        $userWidgetClass = 'App\\Models\\UserWidget';
        if (is_int($widgetId) && $widgetId > 0 && class_exists($userWidgetClass)) {
            try {
                $widget = $userWidgetClass::find($widgetId);
                if (is_object($widget)) {
                    $dashboard = $widget->dashboard ?? null;
                    if (is_object($dashboard) && method_exists($user, 'can') && ! $user->can('view', $dashboard)) {
                        abort(403, 'Unauthorized access to widget');
                    }
                    $rawSettings = $widget->settings ?? null;
                    if (is_array($rawSettings)) {
                        $saved = $rawSettings;
                    }
                }
            } catch (HttpException $e) {
                throw $e;
            } catch (Throwable) {
                // Ignore if host DB/model differs
            }
        }

        $layoutRaw = $request->input('layout', $saved['layout'] ?? $defaults['layout']);
        $layout = $layoutRaw === 'grid' ? 'grid' : 'list';

        $titleRaw = $saved['title'] ?? $defaults['title'];
        $title = is_string($titleRaw) ? trim($titleRaw) : '';

        $refreshRaw = $saved['refresh'] ?? $defaults['refresh'];
        $refresh = is_numeric($refreshRaw) ? max(15, min(3600, (int) $refreshRaw)) : 60;

        return [
            'id' => $widgetId,
            'title' => $title,
            'layout' => $layout,
            'refresh' => $refresh,
        ];
    }
}
