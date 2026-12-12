<?php

declare(strict_types=1);

namespace BadRush\Grapher\Hooks;

use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;

final class SinglePage implements SinglePageHook
{
    public function authorize(Authenticatable $user): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function handle(string $pluginName, array $settings, Authenticatable $user, GrapherDashboardPolicy $policy): array
    {
        $dashboards = [];
        try {
            /** @var Collection<int, GrapherDashboard> $all */
            $all = GrapherDashboard::query()->orderBy('title')->get();
            $dashboards = $all
                ->filter(static fn (GrapherDashboard $d): bool => $policy->view($user, $d))
                ->values()
                ->all();
        } catch (\Throwable) {
            // Table may not be migrated yet
        }

        return [
            'title' => __('grapher::grapher.title'),
            'content_view' => 'grapher::page',
            'dashboards' => $dashboards,
            'canEdit' => $policy->canEdit($user),
        ];
    }
}
