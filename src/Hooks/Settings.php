<?php

declare(strict_types=1);

namespace BadRush\Grapher\Hooks;

use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Contracts\Auth\Authenticatable;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;

final class Settings implements SettingsHook
{
    public function authorize(Authenticatable $user, GrapherDashboardPolicy $policy): bool
    {
        return $policy->canEdit($user);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function handle(string $pluginName, array $settings): array
    {
        return [
            'title' => __('grapher::grapher.settings_title'),
            'content_view' => 'grapher::settings',
            'settings' => array_merge([
                'default_refresh_seconds' => 60,
                'editor_roles' => '',
                'timezone' => LibreNmsBridge::DEFAULT_TIMEZONE,
            ], $settings),
        ];
    }
}
