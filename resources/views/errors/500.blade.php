{{-- Server error page. Shown by Laravel for any 500. Calls: nothing. Receives: the request attribute set by App\Support\Diag. --}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Server error</title>
</head>
<body>
<h1>Server error</h1>
<p>Something went wrong on our side. If you report it, please quote this code:</p>
@php($code = request()->attributes->get('diag_code'))
@if ($code)<p><strong dir="ltr">{{ $code }}</strong></p>@endif
</body>
</html>
