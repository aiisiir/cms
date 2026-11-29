{{--
    Version history of a page or record, with a restore button per version.

    Included by : admin/pages/form and admin/records/form (only when the item exists)
    Data        : revisions (App\Admin\RevisionList::for), restoreRoute (route name taking [item, version]), item.
    Restoring writes the old content back AND adds a new version ("restored from version N"); history is never edited or deleted.
--}}
<section class="adm-card">
  <h2 class="adm-part-title">نسخه‌ها</h2>
  @error('revision')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
  <table class="adm-table">
    <thead><tr><th>نسخه</th><th>زمان</th><th>کاربر</th><th>تغییر در</th><th></th></tr></thead>
    <tbody>
    @foreach ($revisions as $rev)
      <tr>
        <td>{{ $rev['version'] }}</td>
        <td dir="ltr">{{ $rev['at']->setTimezone(config('cms.display_timezone'))->format('Y-m-d H:i') }}</td>
        <td>{{ $rev['who'] }}</td>
        <td>{{ $rev['note'] ?? implode('، ', $rev['changed']) }}</td>
        <td>
          @unless ($loop->first)
          <form method="post" action="{{ route($restoreRoute, [$item, $rev['version']]) }}" class="adm-inline">@csrf<button type="submit" class="adm-btn adm-btn-quiet">بازگردانی</button></form>
          @endunless
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
</section>
