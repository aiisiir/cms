{{--
    Public page shell (the only layout of the public site).

    Called by : App\Http\Controllers\PageController::show()  ->  response()->view('site.document', ...)
    Data from : App\Rendering\PageRenderer::render()  (lang, dir, title, head, links, css, js, body, nonce)
    Calls     : no partials or components; everything inside the page comes from the page's template.
    Raw output: {!! !!} is intentional for head/css/js/body. They are written by the super admin
                (templates and views) or sanitised on save (record content), and inline <script>/<style>
                already carry the CSP nonce (see App\Support\CspNonce::stamp()).
--}}
<!doctype html>
<html lang="{{ $lang }}" dir="{{ $dir }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
@foreach ($links as $link)
@if ($link['type'] === 'style')
<link rel="stylesheet" href="{{ $link['url'] }}">
@endif
@endforeach
{!! $head !!}
@if ($css !== '')
<style nonce="{{ $nonce }}">{!! $css !!}</style>
@endif
</head>
<body>
{!! $body !!}
@foreach ($links as $link)
@if ($link['type'] === 'script')
<script src="{{ $link['url'] }}" nonce="{{ $nonce }}" @if ($link['defer']) defer @endif></script>
@endif
@endforeach
@if ($js !== '')
<script nonce="{{ $nonce }}">{!! $js !!}</script>
@endif
</body>
</html>
