<div style="max-width: 720px; padding: 16px;">
    <h3>{{ __('grapher::grapher.settings_title') }}</h3>

    <form method="POST" action="{{ url('plugin/settings/' . \BadRush\Grapher\Support\LibreNmsBridge::PLUGIN_NAME) }}">
        @csrf
        <input type="hidden" name="plugin_active" value="1">

        <div class="form-group" style="margin-bottom: 14px;">
            <label for="lg-set-refresh">{{ __('grapher::grapher.default_refresh') }}</label>
            <input
                id="lg-set-refresh"
                type="number"
                min="15"
                max="3600"
                class="form-control"
                name="settings[default_refresh_seconds]"
                value="{{ (int) ($settings['default_refresh_seconds'] ?? 60) }}"
            >
        </div>

        <div class="form-group" style="margin-bottom: 14px;">
            <label for="lg-set-roles">{{ __('grapher::grapher.editor_roles') }}</label>
            <input
                id="lg-set-roles"
                type="text"
                class="form-control"
                name="settings[editor_roles]"
                value="{{ (string) ($settings['editor_roles'] ?? '') }}"
                placeholder="noc-engineer, network-ops"
            >
            <p class="help-block">{{ __('grapher::grapher.editor_roles_help') }}</p>
        </div>

        <div class="form-group" style="margin-bottom: 14px;">
            <label for="lg-set-timezone">{{ __('grapher::grapher.timezone') }}</label>
            <input
                id="lg-set-timezone"
                type="text"
                class="form-control"
                name="settings[timezone]"
                value="{{ (string) ($settings['timezone'] ?? \BadRush\Grapher\Support\LibreNmsBridge::DEFAULT_TIMEZONE) }}"
                placeholder="Asia/Jakarta"
            >
            <p class="help-block">{{ __('grapher::grapher.timezone_help') }}</p>
        </div>

        <button type="submit" class="btn btn-primary">{{ __('grapher::grapher.save_settings') }}</button>
    </form>
</div>
