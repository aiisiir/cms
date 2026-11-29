{{--
    Templates list (super admin). Search covers title, name and the markup/css/js text.

    Called by : App\Http\Controllers\Admin\TemplateAdminController::index()
    Extends   : admin.layout.  Data: templates (paginator, with pages_count).  Includes: admin.partials.list-filter.
    Links to  : admin.templates.create / .edit / .duplicate.
--}}
@extends('admin.layout')
@section('title', 'قالب‌ها')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<p><a class="adm-btn" href="{{ route('admin.templates.create') }}">قالب جدید</a></p>
@include('admin.partials.list-filter', ['action' => route('admin.templates'), 'filters' => [], 'sorts' => ['id' => 'تاریخ ساخت', 'title' => 'عنوان', 'name' => 'نام']])
<table class="adm-table">
  <thead><tr><th>عنوان</th><th>نام</th><th>بخش‌ها</th><th>صفحه‌ها</th><th></th></tr></thead>
  <tbody>
  @forelse ($templates as $t)
    <tr>
      <td><a href="{{ route('admin.templates.edit', $t) }}">{{ $t->title }}</a></td>
      <td dir="ltr">{{ $t->name }}</td>
      <td dir="ltr">{{ implode(', ', $t->parts) }}</td>
      <td>{{ $t->pages_count }}</td>
      <td><form method="post" action="{{ route('admin.templates.duplicate', $t) }}" class="adm-inline">@csrf<button type="submit" class="adm-btn adm-btn-quiet">کپی</button></form></td>
    </tr>
  @empty
    <tr><td colspan="5">قالبی نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $templates->links() }}
@endsection
