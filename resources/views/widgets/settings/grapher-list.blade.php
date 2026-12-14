<form role="form" class="dashboard-widget-settings" onsubmit="widget_settings(this); return false;" data-reload="false">
    @csrf
    <div class="form-group">
        <label for="title-{{ $id }}" class="control-label">Widget Title</label>
        <input
            type="text"
            class="form-control"
            name="title"
            id="title-{{ $id }}"
            value="{{ $title }}"
            placeholder="Grapher Dashboards"
        >
    </div>

    <div class="form-group">
        <label for="layout-{{ $id }}" class="control-label">Display Layout</label>
        <select class="form-control" name="layout" id="layout-{{ $id }}">
            <option value="list" @if(($layout ?? 'list') === 'list') selected @endif>Compact List</option>
            <option value="grid" @if(($layout ?? 'list') === 'grid') selected @endif>Tile Grid</option>
        </select>
    </div>

    <div class="form-group">
        <label for="refresh-{{ $id }}" class="control-label">Widget refresh interval (s)</label>
        <input
            type="number"
            step="1"
            min="15"
            max="3600"
            class="form-control"
            name="refresh"
            id="refresh-{{ $id }}"
            value="{{ $refresh }}"
        >
    </div>

    <div style="display: flex; justify-content: flex-end; margin: 8px 0;">
        <button type="submit" class="btn btn-primary">Save</button>
    </div>
</form>
