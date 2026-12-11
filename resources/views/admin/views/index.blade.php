{{--
    Module views list (super admin). Search covers title, name and the markup/css/js text.

    Called by : App\Http\Controllers\Admin\ViewAdminController::index()
    Extends   : admin.layout.  Data: views (paginator), types.  Includes: admin.partials.list-filter.
    Links to  : admin.views.create / .edit / .duplicate.
--}}
@extends('admin.layout')
@section('title', 'نماها')
@section('content')
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.views.create') }}"><x-admin.icon name="plus" />نمای جدید</a></div>
@include('admin.partials.list-filter', ['action' => route('admin.views'), 'filters' => ['module_type' => ['label' => 'نوع ماژول', 'options' => array_combine($types, $types)]], 'sorts' => ['id' => 'تاریخ ساخت', 'title' => 'عنوان', 'name' => 'نام']])
<table class="adm-table">
  <thead><tr><th>عنوان</th><th>نام</th><th>نوع ماژول</th><th>اقدامات</th></tr></thead>
  <tbody>
  @forelse ($views as $v)
    <tr>
      <td>{{ $v->title }}@if ($v->is_preset) (آماده)@endif</td>
      <td dir="ltr">{{ $v->name }}</td>
      <td dir="ltr">{{ $v->module_type ?? '—' }}</td>
      <td class="adm-tree-actions"><a class="adm-iconbtn" href="{{ route('admin.views.edit', $v) }}" title="ویرایش" aria-label="ویرایش"><x-admin.icon name="pencil" /></a><form method="post" action="{{ route('admin.views.duplicate', $v) }}" class="adm-inline">@csrf<button type="submit" class="adm-iconbtn" title="کپی (نسخهٔ مستقل)" aria-label="کپی"><x-admin.icon name="copy" /></button></form></td>
    </tr>
  @empty
    <tr><td colspan="4">نمایی نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $views->links() }}
@endsection
