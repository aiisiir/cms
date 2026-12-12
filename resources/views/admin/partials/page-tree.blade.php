{{--
    The «صفحه‌ها» group of the side menu: "new page", a search + status filter, and the page tree (expand/collapse, scrolls inside the menu).
    Actions are in the right-click menu of a row (or its ⋯ button): view, edit, quick copy, layout, copy…, move…, delete.

    Included by : admin/layout.  Data: entry (from App\Admin\Navigation: label, icon, current, pages = every page as [Page, depth]).
    Calls       : admin.partials.page-nodes (recursive rows).  public/admin/admin.js: [data-page-filter] (client-side filter), [data-ctx], [data-tree-toggle].
    The copy/move dialogs are in admin/pages/transfer (included by the layout).
--}}
@php
  $byParent = collect($entry['pages'])->pluck(0)->groupBy(fn ($p) => $p->parent_id ?? 0);
  $status = ['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی'];
@endphp
<div class="adm-group @if ($entry['current']) is-open @endif" data-group>
  <button type="button" class="adm-group-head" data-group-toggle aria-expanded="{{ $entry['current'] ? 'true' : 'false' }}" title="{{ $entry['label'] }}"><x-admin.icon :name="$entry['icon']" /><span class="adm-label">{{ $entry['label'] }}</span><x-admin.icon name="chevron-down" /></button>
  <div class="adm-group-body adm-ptree-box">
    <a class="adm-ptree-new" href="{{ route('admin.pages.create') }}"><x-admin.icon name="plus" /><span class="adm-label">درج صفحه</span></a>
    <div class="adm-ptree-filter adm-label" data-page-filter>
      <input type="search" data-pf-q placeholder="جست‌وجو در صفحه‌ها…" aria-label="جست‌وجو در صفحه‌ها">
      <select data-pf-status aria-label="وضعیت"><option value="">همهٔ وضعیت‌ها</option>@foreach ($status as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
    </div>
    @if ($byParent->has(0))<div class="adm-ptree-scroll adm-label">@include('admin.partials.page-nodes', ['pages' => $byParent->get(0), 'byParent' => $byParent])</div>@endif
  </div>
</div>
