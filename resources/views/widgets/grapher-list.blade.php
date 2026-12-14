@if(empty($dashboards))
    <div style="padding: 12px 14px; font-size: 12px; opacity: 0.75;">
        No Grapher dashboards configured yet.
        @if(!empty($canEdit))
            <a href="{{ $manageUrl }}" target="_blank" rel="noopener noreferrer" style="margin-left: 6px; font-weight: 600;">Open Builder &nearr;</a>
        @endif
    </div>
@elseif(($layout ?? 'list') === 'grid')
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(175px, 1fr)); gap: 8px; padding: 6px;">
        @foreach($dashboards as $dash)
            <a
                href="{{ $dash['url'] }}"
                target="_blank"
                rel="noopener noreferrer"
                style="display: flex; flex-direction: column; justify-content: space-between; padding: 10px 12px; border-radius: 6px; border: 1px solid rgba(128, 128, 128, 0.28); text-decoration: none; color: inherit; transition: border-color 0.15s ease, background-color 0.15s ease;"
                onmouseover="this.style.borderColor='rgba(56, 189, 248, 0.7)'; this.style.backgroundColor='rgba(128, 128, 128, 0.08)';"
                onmouseout="this.style.borderColor='rgba(128, 128, 128, 0.28)'; this.style.backgroundColor='transparent';"
            >
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 6px;">
                    <span style="font-size: 13px; font-weight: 600; line-height: 1.3; word-break: break-word;">{{ $dash['title'] }}</span>
                    <span aria-hidden="true" style="font-size: 13px; font-weight: 700; opacity: 0.75; flex-shrink: 0;">&#8599;</span>
                </div>
                <div style="margin-top: 8px; font-size: 11.5px; opacity: 0.7; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;">
                    {{ $dash['panelCount'] }} {{ $dash['panelCount'] === 1 ? 'panel' : 'panels' }} &middot; {{ $dash['timeframe'] }}
                </div>
            </a>
        @endforeach
    </div>
@else
    <div style="display: flex; flex-direction: column;">
        @foreach($dashboards as $dash)
            <a
                href="{{ $dash['url'] }}"
                target="_blank"
                rel="noopener noreferrer"
                style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 9px 12px; border-bottom: 1px solid rgba(128, 128, 128, 0.2); text-decoration: none; color: inherit; transition: background-color 0.15s ease;"
                onmouseover="this.style.backgroundColor='rgba(128, 128, 128, 0.10)';"
                onmouseout="this.style.backgroundColor='transparent';"
            >
                <div style="min-width: 0; flex: 1;">
                    <div style="font-size: 13px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $dash['title'] }}</div>
                    <div style="font-size: 11.5px; opacity: 0.7; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;">
                        {{ $dash['panelCount'] }} {{ $dash['panelCount'] === 1 ? 'panel' : 'panels' }} &middot; {{ $dash['timeframe'] }}
                    </div>
                </div>
                <span aria-hidden="true" style="font-size: 13px; font-weight: 700; opacity: 0.75; flex-shrink: 0;">&#8599;</span>
            </a>
        @endforeach
    </div>
@endif
