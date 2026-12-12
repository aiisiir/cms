{{--
    Bottom of an edit form: a second Save button (the top one lives in admin/partials/toolbar) and the way back.
    Included by : inside the <form> of every edit/create screen. Data: back (URL of the list).
--}}
<p class="adm-req-note"><b class="adm-req">*</b> فیلد الزامی؛ بقیه اختیاری‌اند.</p>
<div class="adm-toolbar adm-toolbar-bottom">
  <button type="submit" class="adm-btn"><x-admin.icon name="save" />ذخیره</button>
  @isset ($back)<a class="adm-btn-ghost" href="{{ $back }}"><x-admin.icon name="list" />بازگشت به فهرست</a>@endisset
</div>
