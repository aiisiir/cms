{{--
    The icon buttons at the end of a list row: edit, one-click copy (optional), quick delete (optional).

    Included by : the index screens and the tree nodes.  Data: edit (URL), duplicate (URL or null), delete ([url, confirm text] or null).
    Deleting asks first; the controller still applies its own rules (in use, has children...) and answers with the reason.
--}}
<a class="adm-iconbtn" href="{{ $edit }}" title="ویرایش" aria-label="ویرایش"><x-admin.icon name="pencil" /></a>
@if (! empty($duplicate))<form method="post" action="{{ $duplicate }}" class="adm-inline">@csrf<button type="submit" class="adm-iconbtn" title="کپی (نسخهٔ مستقل)" aria-label="کپی"><x-admin.icon name="copy" /></button></form>@endif
@if (! empty($delete))<form method="post" action="{{ $delete[0] }}" class="adm-inline">@csrf @method('DELETE')<button type="submit" class="adm-iconbtn is-danger" data-confirm="{{ $delete[1] }}" title="حذف" aria-label="حذف"><x-admin.icon name="trash-2" /></button></form>@endif
