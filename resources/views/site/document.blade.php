{{--
    Public page shell (the only layout of the public site).

    Called by : App\Http\Controllers\PageController::show()  ->  response()->view('site.document', ...)
    Data from : App\Rendering\PageRenderer::render()  (lang, dir, title, headHtml, endHtml, document, body, nonce)
    Calls     : no partials or components; everything inside the page comes from the page's template.
    Raw output: {!! !!} is intentional for document/headHtml/endHtml/body. They are written by the super admin
                (templates and views), built from checked head items (App\Support\TemplateHead) or sanitised on save
                (record content), and inline <script>/<style> already carry the CSP nonce (see App\Support\CspNonce::stamp()).
                A template in mode `document` brings its own <html>: then `document` is printed as it is.
--}}
@if (($document ?? null) !== null){!! $document !!}@else<!doctype html>
<html lang="{{ $lang }}" dir="{{ $dir }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
{!! $headHtml !!}</head>
<body>
{!! $body !!}
{!! $endHtml !!}</body>
</html>
@endif
