{{--
    Module views list (super admin). Search covers title, name and the markup/css/js text.

    Called by : App\Http\Controllers\Admin\ViewAdminController::index()
    Extends   : admin.layout.  Data: views (paginator), types, kinds.  Includes: admin.partials.list-filter.
    Links to  : admin.views.create / .edit / .duplicate.
--}}
@extends('admin.layout')
@section('title', 'نماها')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<p><a class="adm-btn" href="{{ route('admin.views.create') }}">نمای جدید</a></p>
@include('admin.partials.list-filter', ['action' => route('admin.views'), 'filters' => ['kind' => ['label' => 'نوع نما', 'options' => array_combine($kinds, $kinds)], 'module_type' => ['label' => 'نوع ماژول', 'options' => array_combine($types, $types)]], 'sorts' => ['id' => 'تاریخ ساخت', 'title' => 'عنوان', 'name' => 'نام']])
<table class="adm-table">
  <thead><tr><th>عنوان</th><th>نام</th><th>نوع نما</th><th>نوع ماژول</th><th></th></tr></thead>
  <tbody>
  @forelse ($views as $v)
    <tr>
      <td><a href="{{ route('admin.views.edit', $v) }}">{{ $v->title }}</a>@if ($v->is_preset) (آماده)@endif</td>
      <td dir="ltr">{{ $v->name }}</td>
      <td dir="ltr">{{ $v->kind }}</td>
      <td dir="ltr">{{ $v->module_type ?? '—' }}</td>
      <td><form method="post" action="{{ route('admin.views.duplicate', $v) }}" class="adm-inline">@csrf<button type="submit" class="adm-btn adm-btn-quiet">کپی</button></form></td>
    </tr>
  @empty
    <tr><td colspan="5">نمایی نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $views->links() }}
@endsection
