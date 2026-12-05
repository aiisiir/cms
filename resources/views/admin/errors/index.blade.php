{{--
    Error log list. Search by reference code, class, message or path; optional date range (?from, ?to).

    Called by : App\Http\Controllers\Admin\ErrorLogController::index()
    Extends   : admin.layout.  Data: errors (paginator).  Includes: admin.partials.list-filter.  Links to: admin.errors.show.
--}}
@extends('admin.layout')
@section('title', 'خطاها')
@section('content')
@include('admin.partials.list-filter', ['action' => route('admin.errors'), 'filters' => [], 'sorts' => null, 'dates' => true])
<table class="adm-table">
  <thead><tr><th>کد</th><th>زمان</th><th>خطا</th><th>نشانی</th></tr></thead>
  <tbody>
  @forelse ($errors as $e)
    <tr>
      <td dir="ltr"><a href="{{ route('admin.errors.show', $e) }}">{{ $e->code }}</a></td>
      <td dir="ltr">{{ $e->created_at->setTimezone(config('cms.display_timezone'))->format('Y-m-d H:i') }}</td>
      <td dir="ltr">{{ class_basename($e->class) }}: {{ \Illuminate\Support\Str::limit($e->message, 100) }}</td>
      <td dir="ltr">{{ $e->path }}</td>
    </tr>
  @empty
    <tr><td colspan="4">خطایی ثبت نشده است.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $errors->links() }}
@endsection
