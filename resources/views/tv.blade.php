@extends('grapher::standalone')

@section('title', $title ?? 'NOC TV Display')

@section('content')
    @foreach(($assets['css'] ?? []) as $cssHref)
        <link rel="stylesheet" href="{{ $cssHref }}">
    @endforeach

    <div
        id="grapher-tv-app"
        data-bootstrap='@json($bootstrap)'
    ></div>

    @foreach(($assets['js'] ?? []) as $jsSrc)
        <script type="module" src="{{ $jsSrc }}"></script>
    @endforeach
@endsection
