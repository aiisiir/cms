{{--
    Bar at the top of every edit screen: Save (submits the form below by its id), side links, and the danger action at the far end.

    Included by : the edit/create screens (pages, records, templates, ...), outside their <form>.
    Data        : form (id of the form to submit), back (URL of the list), links (list of [href, icon, label], optional),
                  duplicate (optional URL: one-click independent copy, a POST), copyDialog (optional URL: opens the page "copy to…" dialog, which asks shared or new modules), delete (optional [url, confirm text]; a POST form with DELETE, asks in the confirm dialog first).
    The danger button is only here, never beside Save at the bottom.
--}}
<div class="adm-toolbar">
  <button type="submit" form="{{ $form }}" class="adm-btn"><x-admin.icon name="save" />ذخیره</button>
  @isset ($back)<a class="adm-btn-ghost adm-back" href="{{ $back }}"><x-admin.icon name="list" />بازگشت به فهرست</a>@endisset
  @foreach ($links ?? [] as [$href, $icon, $label])<a class="adm-btn-ghost" href="{{ $href }}"><x-admin.icon :name="$icon" />{{ $label }}</a>@endforeach
  @isset ($copyDialog)<button type="button" class="adm-btn-ghost" data-page-copy="{{ $copyDialog }}"><x-admin.icon name="copy" />کپی</button>@endisset
  @isset ($duplicate)<form method="post" action="{{ $duplicate }}" class="adm-inline">@csrf<button type="submit" class="adm-btn-ghost"><x-admin.icon name="copy" />کپی</button></form>@endisset
  @isset ($delete)
  <form method="post" action="{{ $delete[0] }}" class="adm-toolbar-end">@csrf @method('DELETE')
    <button type="submit" class="adm-btn-ghost is-danger" data-confirm="{{ $delete[1] }}"><x-admin.icon name="trash-2" />حذف</button>
  </form>
  @endisset
</div>
