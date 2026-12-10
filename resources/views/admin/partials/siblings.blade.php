{{--
    "Other items of this kind" column beside a form: each with icons for view output / layout / edit.

    Included by : the @section('aside') of the edit screens.  Data: title (heading), items (App\Admin\Siblings::*), current (id or null), create (URL, optional).
--}}
<h2 class="adm-part-title">{{ $title }}</h2>
@isset ($create)<a class="adm-btn-ghost adm-sib-new" href="{{ $create }}"><x-admin.icon name="plus" />جدید</a>@endisset
<ul class="adm-siblings">
@foreach ($items as $item)
  <li @class(['is-current' => ($current ?? null) === $item['id']])>
    <a class="adm-sib-title" href="{{ $item['edit'] }}" title="{{ $item['title'] }}">{{ $item['title'] }}@isset ($item['meta'])<small class="adm-sib-meta">{{ $item['meta'] }}</small>@endisset</a>
    @isset ($item['view'])<a class="adm-iconbtn" href="{{ $item['view'] }}" target="_blank" rel="noopener" title="مشاهدهٔ خروجی" aria-label="مشاهدهٔ خروجی"><x-admin.icon name="eye" /></a>@endisset
    @isset ($item['layout'])<a class="adm-iconbtn" href="{{ $item['layout'] }}" title="مدیریت چیدمان" aria-label="مدیریت چیدمان"><x-admin.icon name="layout-template" /></a>@endisset
    <a class="adm-iconbtn" href="{{ $item['edit'] }}" title="ویرایش" aria-label="ویرایش"><x-admin.icon name="pencil" /></a>
  </li>
@endforeach
</ul>
