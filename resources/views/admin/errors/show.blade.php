{{--
    One logged error with everything the log kept (trace, request path, what the caller knew).

    Called by : App\Http\Controllers\Admin\ErrorLogController::show()
    Extends   : admin.layout.  Data: error.  Links to: admin.errors.
--}}
@extends('admin.layout')
@section('title', $error->code)
@section('content')
<dl class="adm-card adm-facts" dir="ltr">
  <dt>time</dt><dd>{{ $error->created_at->setTimezone(config('cms.display_timezone'))->format('Y-m-d H:i:s') }}</dd>
  <dt>error</dt><dd>{{ $error->class }}: {{ $error->message }}</dd>
  <dt>where</dt><dd>{{ $error->file }}:{{ $error->line }}</dd>
  <dt>request</dt><dd>{{ $error->method }} {{ $error->path }}</dd>
  <dt>user / ip</dt><dd>{{ $error->user_id }} / {{ $error->ip }}</dd>
  <dt>context</dt><dd>{{ json_encode($error->context) }}</dd>
</dl>
<pre class="adm-card adm-trace" dir="ltr">{{ $error->trace }}</pre>
<p><a href="{{ route('admin.errors') }}">بازگشت</a></p>
@endsection
