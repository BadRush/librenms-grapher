<?php

declare(strict_types=1);

namespace BadRush\Grapher\Policies;

use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Contracts\Auth\Authenticatable;

final class GrapherDashboardPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    public function view(Authenticatable $user, GrapherDashboard $dashboard): bool
    {
        return true;
    }

    public function create(Authenticatable $user): bool
    {
        return $this->canEdit($user);
    }

    public function update(Authenticatable $user, GrapherDashboard $dashboard): bool
    {
        return $this->canEdit($user);
    }

    public function delete(Authenticatable $user, GrapherDashboard $dashboard): bool
    {
        return $this->canEdit($user);
    }

    public function canEdit(Authenticatable $user): bool
    {
        if (LibreNmsBridge::userHasRole($user, 'admin')) {
            return true;
        }

        if (LibreNmsBridge::userHasPermission($user, LibreNmsBridge::EDIT_PERMISSION)) {
            return true;
        }

        $settings = LibreNmsBridge::pluginSettings();
        $editorRolesRaw = $settings['editor_roles'] ?? '';
        if (is_string($editorRolesRaw) && trim($editorRolesRaw) !== '') {
            $allowedRoles = array_map('trim', explode(',', $editorRolesRaw));
            foreach ($allowedRoles as $role) {
                if ($role !== '' && LibreNmsBridge::userHasRole($user, $role)) {
                    return true;
                }
            }
        }

        return false;
    }
}
