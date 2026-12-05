{{--
    One level of "the pages this module is on" (a tree: each page under its parent pages; calls itself for the sub-pages).

    Included by : admin/modules/form (the «صفحه‌ها» tab) and itself.  Data: pages (this level), byParent, placedIds (pages that really hold the module; the others are only parents).
    Links to    : admin.pages.layout (the edit button of a page that holds the module).
--}}
<ul class="adm-tree">
@foreach ($pages as $page)
  <li class="adm-tree-item">
    <div class="adm-tree-row">
      <span class="adm-tree-spacer"></span>
      <span @class(['adm-tree-title', 'is-muted' => ! in_array($page->id, $placedIds)])>{{ $page->title ?: $page->name }}</span>
      @if (in_array($page->id, $placedIds))<a class="adm-iconbtn" href="{{ route('admin.pages.layout', $page) }}" title="مدیریت چیدمان این صفحه" aria-label="مدیریت چیدمان این صفحه"><x-admin.icon name="pencil" /></a>@endif
    </div>
    @if ($byParent->has($page->id))@include('admin.modules.page-node', ['pages' => $byParent->get($page->id)])@endif
  </li>
@endforeach
</ul>
