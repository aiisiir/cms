{{--
    The trash.

    Called by : App\Http\Controllers\Admin\TrashController::index()
    Extends   : admin.layout.  Data: groups (type => label + items), days (retention).
    Posts to  : admin.trash.restore, admin.trash.purge (permanent, with history).
--}}
@extends('admin.layout')
@section('title', 'زباله‌دان')
@section('content')
@error('purge')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
<p>موردهای حذف‌شده {{ $days }} روز اینجا می‌مانند و قابل بازگردانی‌اند؛ بعد از آن خودشان و تاریخچه‌شان برای همیشه پاک می‌شوند.</p>
@foreach ($groups as $type => $group)
  <h2 class="adm-part-title">{{ $group['label'] }}</h2>
  <table class="adm-table">
    <thead><tr><th>مورد</th><th>حذف شده در</th><th>مانده تا حذف نهایی</th><th>اقدامات</th></tr></thead>
    <tbody>
    @forelse ($group['items'] as $item)
      <tr>
        <td><span class="adm-clip" title="{{ $item->title ?: $item->name }}">{{ $item->title ?: $item->name }}</span></td>
        <td dir="ltr">{{ $item->deleted_at->setTimezone(config('cms.display_timezone'))->format('Y-m-d H:i') }}</td>
        <td>{{ max(0, (int) ceil($days - $item->deleted_at->diffInDays(now()))) }} روز</td>
        <td class="adm-tree-actions">
          <form method="post" action="{{ route('admin.trash.restore', [$type, $item->id]) }}" class="adm-inline">@csrf<button type="submit" class="adm-btn-ghost"><x-admin.icon name="undo-2" />بازگردانی</button></form>
          <form method="post" action="{{ route('admin.trash.purge', [$type, $item->id]) }}" class="adm-inline">@csrf @method('DELETE')<button type="submit" class="adm-btn-ghost is-danger" data-confirm="این مورد برای همیشه و همراه با تاریخچه‌اش حذف شود؟"><x-admin.icon name="trash-2" />حذف نهایی</button></form>
        </td>
      </tr>
    @empty
      <tr><td colspan="4">خالی است.</td></tr>
    @endforelse
    </tbody>
  </table>
@endforeach
@endsection
