{{--
    Records of one collection.

    Called by : App\Http\Controllers\Admin\RecordAdminController::index()
    Extends   : admin.layout.  Data: collection, records (paginator), locales.  Includes: admin.partials.list-filter.  Links to: admin.records.create / .edit, admin.collections.
--}}
@extends('admin.layout')
@section('title', $collection->title)
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<p class="adm-actions"><a class="adm-btn" href="{{ route('admin.records.create', $collection) }}">رکورد جدید</a> <a href="{{ route('admin.collections') }}">همهٔ مجموعه‌ها</a></p>
@php($status = ['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی'])
@include('admin.partials.list-filter', ['action' => route('admin.records', $collection), 'filters' => ['status' => ['label' => 'وضعیت', 'options' => $status], 'language' => ['label' => 'زبان', 'options' => $locales]], 'sorts' => ['record_date' => 'تاریخ', 'id' => 'تاریخ ساخت', 'name' => 'نام', 'title' => 'عنوان']])
<table class="adm-table">
  <thead><tr><th>نام</th><th>عنوان</th><th>زبان</th><th>تاریخ</th><th>وضعیت</th></tr></thead>
  <tbody>
  @forelse ($records as $record)
    <tr>
      <td><a href="{{ route('admin.records.edit', $record) }}">{{ $record->name }}</a></td>
      <td>{{ $record->title }}</td>
      <td>{{ $record->language }}</td>
      <td dir="ltr">{{ $record->record_date_jalali }}</td>
      <td><span class="adm-badge adm-badge-{{ $record->status->value }}">{{ $status[$record->status->value] }}</span></td>
    </tr>
  @empty
    <tr><td colspan="5">این مجموعه رکوردی ندارد.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $records->links() }}
@endsection
