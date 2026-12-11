{{--
    Records of one type.

    Called by : App\Http\Controllers\Admin\RecordAdminController::index()
    Extends   : admin.layout.  Data: type, label, records (paginator), locales.  Includes: admin.partials.list-filter.  Links to: admin.records.create / .edit.
--}}
@extends('admin.layout')
@section('title', $label)
@section('content')
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.records.create', $type) }}"><x-admin.icon name="plus" />رکورد جدید</a></div>
@php($status = ['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی'])
@include('admin.partials.list-filter', ['action' => route('admin.records', $type), 'filters' => ['status' => ['label' => 'وضعیت', 'options' => $status], 'language' => ['label' => 'زبان', 'options' => $locales]], 'sorts' => ['record_date' => 'تاریخ', 'id' => 'تاریخ ساخت', 'name' => 'نام', 'title' => 'عنوان']])
<table class="adm-table">
  <thead><tr><th>نام</th><th>عنوان</th><th>زبان</th><th>تاریخ</th><th>وضعیت</th><th>اقدامات</th></tr></thead>
  <tbody>
  @forelse ($records as $record)
    <tr>
      <td>{{ $record->name }}</td>
      <td>{{ $record->title }}</td>
      <td>{{ $record->language }}</td>
      <td dir="ltr">{{ $record->record_date_jalali }}</td>
      <td><span class="adm-badge adm-badge-{{ $record->status->value }}">{{ $status[$record->status->value] }}</span></td>
      <td><a class="adm-iconbtn" href="{{ route('admin.records.edit', $record) }}" title="ویرایش" aria-label="ویرایش"><x-admin.icon name="pencil" /></a><form method="post" action="{{ route('admin.records.duplicate', $record) }}" class="adm-inline">@csrf<button type="submit" class="adm-iconbtn" title="کپی (نسخهٔ مستقل)" aria-label="کپی"><x-admin.icon name="copy" /></button></form></td>
    </tr>
  @empty
    <tr><td colspan="6">رکوردی از این نوع نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $records->links() }}
@endsection
