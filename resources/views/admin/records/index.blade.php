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
      <td><span class="adm-clip" title="{{ $record->name }}">{{ $record->name }}</span></td>
      <td><span class="adm-clip" title="{{ $record->title }}">{{ $record->title }}</span></td>
      <td>{{ $record->language }}</td>
      <td dir="ltr">{{ $record->record_date_jalali }}</td>
      <td><span class="adm-badge adm-badge-{{ $record->status->value }}">{{ $status[$record->status->value] }}</span></td>
      <td>@include('admin.partials.row-actions', ['edit' => route('admin.records.edit', $record), 'duplicate' => route('admin.records.duplicate', $record), 'delete' => [route('admin.records.destroy', $record), 'رکورد به زباله‌دان برود؟']])</td>
    </tr>
  @empty
    <tr><td colspan="6">رکوردی از این نوع نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $records->links() }}
@endsection
