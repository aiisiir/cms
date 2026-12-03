{{--
    The two dialogs of the page tree: "copy to..." and "move to...". Each asks where the result goes: a target page
    (or the top level) and whether inside it, before it or after it. A copy may also get its own copies of the modules.

    Included by : admin/pages/index.  Data: targets (all pages as [Page, depth]).
    public/admin/admin.js sets the form action from the clicked row ([data-ctx-fill="action"]) and hides the page itself in the move tree ([data-hide-id]).
--}}
@foreach ([['adm-copy', 'کپی صفحه کجا قرار بگیرد؟', 'کپی', true], ['adm-move', 'صفحه به کجا منتقل شود؟', 'انتقال', false]] as [$id, $heading, $submit, $withModules])
<dialog class="adm-dialog" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
  <form method="post" action="#" class="adm-dialog-box" data-ctx-fill="action">
    @csrf
    <h2 class="adm-part-title" id="{{ $id }}-title">{{ $heading }}</h2>
    <ul class="adm-dialog-tree">
      <li><label><input type="radio" name="target_id" value="" data-pick-first checked><x-admin.icon name="house" />سطح اول (بدون صفحهٔ مادر)</label></li>
      @foreach ($targets as [$target, $depth])
      <li class="adm-indent-{{ min($depth, 6) }}" @unless ($withModules) data-hide-id="{{ $target->id }}" @endunless><label><input type="radio" name="target_id" value="{{ $target->id }}"><x-admin.icon name="file-text" />{{ $target->title ?: $target->name }}</label></li>
      @endforeach
    </ul>
    <label class="adm-field">جایگاه نسبت به صفحهٔ انتخاب‌شده
      <select name="mode"><option value="inside">داخل آن (زیرصفحه)</option><option value="before">قبل از آن</option><option value="after">بعد از آن</option></select>
    </label>
    @if ($withModules)<label class="adm-check"><input type="checkbox" name="clone_modules" value="1"> ماژول‌ها هم کپی مستقل شوند (وگرنه مشترک می‌مانند)</label>@endif
    <div class="adm-actions"><button type="submit" class="adm-btn">{{ $submit }}</button><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>انصراف</button></div>
  </form>
</dialog>
@endforeach
