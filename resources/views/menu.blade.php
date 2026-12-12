<li class="dropdown-submenu">
    <a href="{{ route('grapher.index') }}">
        <i class="fa fa-area-chart fa-fw fa-lg" aria-hidden="true"></i>
        {{ __('grapher::grapher.title') }}
    </a>
    @if(!empty($dashboards))
        <ul class="dropdown-menu">
            <li><a href="{{ route('grapher.index') }}">{{ __('grapher::grapher.title') }} &mdash; Manage</a></li>
            <li role="separator" class="divider"></li>
            @foreach($dashboards as $dash)
                <li>
                    <a href="{{ route('grapher.tv', $dash) }}">{{ $dash->title }}</a>
                </li>
            @endforeach
        </ul>
    @endif
</li>
