<div style="padding: 16px;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px;">
        <h3 style="margin: 0;">{{ __('grapher::grapher.title') }}</h3>
        @if(!empty($canEdit))
            <a href="{{ route('grapher.index') }}" class="btn btn-primary btn-sm">Open Builder</a>
        @endif
    </div>

    @if(empty($dashboards))
        <p class="text-muted">No NOC TV dashboards configured yet.</p>
    @else
        <div class="list-group">
            @foreach($dashboards as $dash)
                <div class="list-group-item" style="display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <strong>{{ $dash->title }}</strong>
                        <span class="text-muted" style="margin-left: 8px;">{{ $dash->default_timeframe }} · {{ $dash->layout_cols }} cols</span>
                    </div>
                    <div>
                        <a href="{{ route('grapher.tv', $dash) }}" class="btn btn-default btn-xs" target="_blank">Open TV Display</a>
                        @if(!empty($canEdit))
                            <a href="{{ route('grapher.edit', $dash) }}" class="btn btn-primary btn-xs">Edit</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
