<?php

declare(strict_types=1);

namespace BadRush\Grapher\Hooks;

use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;

final class MenuEntry implements MenuEntryHook
{
    public function authorize(Authenticatable $user): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function handle(string $pluginName, array $settings, Authenticatable $user, GrapherDashboardPolicy $policy): array
    {
        $dashboards = [];
        try {
            /** @var Collection<int, GrapherDashboard> $all */
            $all = GrapherDashboard::query()->orderBy('title')->get();
            $dashboards = $all
                ->filter(static fn (GrapherDashboard $d): bool => $policy->view($user, $d))
                ->take(20)
                ->values()
                ->all();
        } catch (\Throwable) {
            // Table may not be migrated yet
        }

        return ['grapher::menu', [
            'pluginName' => $pluginName,
            'dashboards' => $dashboards,
            'canEdit' => $policy->canEdit($user),
        ]];
    }
}
