{{--
    One level of the page tree (calls itself for the sub-pages).

    Included by : admin/pages/index and itself.  Data: pages (this level), byParent, status (labels).
    The row's data-ctx is the right-click menu (read by public/admin/admin.js).
--}}
<ul class="adm-tree">
@foreach ($pages as $page)
  @php
    $view = '/'.$page->language.($page->is_home ? '' : '/'.$page->slug);
    $menu = [
      ['label' => 'مشاهدهٔ صفحه', 'icon' => 'eye', 'href' => $view, 'target' => '_blank'],
      ['label' => 'ویرایش', 'icon' => 'pencil', 'href' => route('admin.pages.edit', $page)],
      ['label' => 'کپی سریع', 'icon' => 'copy', 'post' => route('admin.pages.duplicate', $page)],
      ['label' => 'مدیریت چیدمان', 'icon' => 'layout-template', 'href' => route('admin.pages.layout', $page)],
      ['label' => 'کپی…', 'icon' => 'copy', 'dialog' => 'adm-copy', 'action' => route('admin.pages.copy', $page), 'id' => $page->id],
      ['label' => 'انتقال…', 'icon' => 'folder-input', 'dialog' => 'adm-move', 'action' => route('admin.pages.move', $page), 'id' => $page->id],
    ];
    $kids = $byParent->get($page->id, collect());
  @endphp
  <li class="adm-tree-item">
    <div class="adm-tree-row" data-ctx="{{ json_encode($menu, JSON_UNESCAPED_UNICODE) }}">
      @if ($kids->isNotEmpty())<button type="button" class="adm-tree-toggle" data-tree-toggle aria-label="باز/بسته"><x-admin.icon name="chevron-down" /></button>@else<span class="adm-tree-spacer"></span>@endif
      <a class="adm-tree-title" href="{{ route('admin.pages.edit', $page) }}">{{ $page->title ?: $page->name }}</a>
      <span class="adm-tree-status">@if ($page->is_home)<span class="adm-badge">صفحهٔ اصلی</span> @endif<span class="adm-badge adm-badge-{{ $page->status->value }}">{{ $status[$page->status->value] }}</span></span>
      <span class="adm-tree-meta" dir="ltr">/{{ $page->language }}/{{ $page->slug }}</span>
      <span class="adm-tree-actions">
        <a class="adm-iconbtn" href="{{ $view }}" target="_blank" rel="noopener" title="مشاهدهٔ صفحه" aria-label="مشاهدهٔ صفحه"><x-admin.icon name="eye" /></a>
        <a class="adm-iconbtn" href="{{ route('admin.pages.layout', $page) }}" title="مدیریت چیدمان" aria-label="مدیریت چیدمان"><x-admin.icon name="layout-template" /></a>
        <a class="adm-iconbtn" href="{{ route('admin.pages.edit', $page) }}" title="ویرایش" aria-label="ویرایش"><x-admin.icon name="pencil" /></a>
        <form method="post" action="{{ route('admin.pages.duplicate', $page) }}" class="adm-inline">@csrf<button type="submit" class="adm-iconbtn" title="کپی (نسخهٔ مستقل)" aria-label="کپی"><x-admin.icon name="copy" /></button></form>
        <button type="button" class="adm-iconbtn" data-ctx-open title="بیشتر" aria-label="بیشتر"><x-admin.icon name="ellipsis" /></button>
      </span>
    </div>
    @if ($kids->isNotEmpty())@include('admin.pages.node', ['pages' => $kids])@endif
  </li>
@endforeach
</ul>
