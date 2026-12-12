@extends('grapher::standalone')

@section('title', $title ?? 'LibreNMS Grapher')

@section('content')
    @foreach(($assets['css'] ?? []) as $cssHref)
        <link rel="stylesheet" href="{{ $cssHref }}">
    @endforeach

    <div
        id="grapher-builder-app"
        data-bootstrap='@json($bootstrap)'
    ></div>

    @foreach(($assets['js'] ?? []) as $jsSrc)
        <script type="module" src="{{ $jsSrc }}"></script>
    @endforeach
@endsection
