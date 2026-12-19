{{--
    Folders of public/theme: the zip contents of full-HTML templates.

    Called by : App\Http\Controllers\Admin\ThemeFolderController::index()
    Extends   : admin.layout.  Data: folders (name, exists, files, bytes, templates, pages, status), days (trash retention).
    Links to  : admin.templates.edit, admin.pages.edit.  Read-only: folders are created and removed by saving or deleting templates.
--}}
@extends('admin.layout')
@section('title', 'متعلقات قالب‌ها')
@section('content')
@php($labels = ['used' => 'در حال استفاده', 'unused' => 'بدون قالب', 'orphan' => 'قالبش در زباله‌دان است', 'missing' => 'پوشه هنوز ساخته نشده'])
<p class="adm-hint"><button type="button" class="adm-iconbtn" data-dialog-open="adm-help-folders" aria-label="راهنمای پوشه‌ها" title="راهنما"><x-admin.icon name="info" /></button> راهنمای این صفحه</p>
<dialog class="adm-dialog" id="adm-help-folders" aria-labelledby="adm-help-folders-title">
  <div class="adm-dialog-box">
    <h2 class="adm-part-title" id="adm-help-folders-title">پوشه‌های متعلقات قالب</h2>
    <p>پوشه‌های <bdi dir="ltr">public/theme</bdi>؛ هر قالب HTML کامل یک پوشه دارد و چند قالب می‌توانند یک پوشه را شریک باشند. پوشهٔ «بدون قالب» معمولاً از آپلود دستی (FTP) مانده است. پوشهٔ <bdi dir="ltr">--orphan</bdi> با قالبش {{ $days }} روز در زباله‌دان می‌ماند و بعد پاک می‌شود.</p>
    <div class="adm-actions"><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
  </div>
</dialog>
<table class="adm-table">
  <thead><tr><th>پوشه</th><th>وضعیت</th><th>فایل‌ها</th><th>حجم</th><th>قالب‌ها</th><th>صفحه‌ها</th></tr></thead>
  <tbody>
  @forelse ($folders as $f)
    <tr>
      <td dir="ltr"><span class="adm-clip" title="{{ $f['name'] }}">{{ $f['name'] }}</span></td>
      <td><span class="adm-badge adm-badge-{{ $f['status'] === 'used' ? 'published' : 'draft' }}">{{ $labels[$f['status']] }}</span></td>
      <td>{{ $f['files'] }}</td>
      <td dir="ltr">{{ $f['bytes'] >= 1048576 ? number_format($f['bytes'] / 1048576, 1).' MB' : number_format($f['bytes'] / 1024).' KB' }}</td>
      <td>@forelse ($f['templates'] as $t)@if ($t['trashed']){{ $t['title'] }} (در زباله‌دان)@else<a href="{{ route('admin.templates.edit', $t['id']) }}">{{ $t['title'] }}</a>@endif{{ ! $loop->last ? '، ' : '' }}@empty—@endforelse</td>
      <td>@forelse ($f['pages'] as $p)<a href="{{ route('admin.pages.edit', $p['id']) }}">{{ $p['title'] }}</a>{{ ! $loop->last ? '، ' : '' }}@empty—@endforelse</td>
    </tr>
  @empty
    <tr><td colspan="6">هنوز پوشه‌ای نیست.</td></tr>
  @endforelse
  </tbody>
</table>
@endsection
