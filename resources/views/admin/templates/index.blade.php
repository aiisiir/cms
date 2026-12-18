{{--
    Templates list (super admin). Search covers title, name and the markup/css/js text.

    Called by : App\Http\Controllers\Admin\TemplateAdminController::index()
    Extends   : admin.layout.  Data: templates (paginator, with pages_count).  Includes: admin.partials.list-filter.
    Links to  : admin.templates.create / .edit / .duplicate.
--}}
@extends('admin.layout')
@section('title', 'قالب‌ها')
@section('content')
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.templates.create') }}"><x-admin.icon name="plus" />قالب جدید</a></div>
@include('admin.partials.list-filter', ['action' => route('admin.templates'), 'filters' => [], 'sorts' => ['id' => 'تاریخ ساخت', 'title' => 'عنوان', 'name' => 'نام']])
<table class="adm-table">
  <thead><tr><th>عنوان</th><th>نام</th><th>بخش‌ها</th><th>صفحه‌ها</th><th>اقدامات</th></tr></thead>
  <tbody>
  @forelse ($templates as $t)
    <tr>
      <td><span class="adm-clip" title="{{ $t->title }}">{{ $t->title }}</span></td>
      <td dir="ltr">{{ $t->name }}</td>
      <td dir="ltr">{{ implode(', ', $t->parts) }}</td>
      <td>{{ $t->pages_count }}</td>
      <td class="adm-tree-actions">@include('admin.partials.row-actions', ['edit' => route('admin.templates.edit', $t), 'duplicate' => route('admin.templates.duplicate', $t), 'delete' => [route('admin.templates.destroy', $t), 'قالب حذف شود؟ اگر صفحه‌ای از آن استفاده کند حذف نمی‌شود.']])</td>
    </tr>
  @empty
    <tr><td colspan="5">قالبی نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $templates->links() }}
@endsection
