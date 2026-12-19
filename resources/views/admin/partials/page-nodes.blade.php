{{--
    One level of the sidebar page tree (calls itself for the sub-pages).

    Included by : admin.partials.page-tree and itself.  Data: pages (this level), byParent.
    The row's data-ctx is the right-click menu (public/admin/admin.js); data-title/-status feed the menu filter.
--}}
<ul class="adm-ptree">
@foreach ($pages as $page)
  @php
    $view = '/'.$page->language.($page->is_home ? '' : '/'.$page->slug);
    $name = $page->title ?: $page->name;
    $ctx = [
      ['label' => 'مشاهدهٔ صفحه', 'icon' => 'eye', 'href' => $view, 'target' => '_blank'],
      ['label' => 'ویرایش', 'icon' => 'pencil', 'href' => route('admin.pages.edit', $page)],
      ['label' => 'مدیریت چیدمان', 'icon' => 'layout-template', 'href' => route('admin.pages.layout', $page)],
      ['label' => 'کپی سریع', 'icon' => 'copy', 'post' => route('admin.pages.duplicate', $page)],
      ['label' => 'کپی…', 'icon' => 'copy', 'dialog' => 'adm-copy', 'action' => route('admin.pages.copy', $page), 'id' => $page->id],
      ['label' => 'انتقال…', 'icon' => 'folder-input', 'dialog' => 'adm-move', 'action' => route('admin.pages.move', $page), 'id' => $page->id],
    ];
    $page->is_home || $ctx[] = ['label' => 'حذف', 'icon' => 'trash-2', 'delete' => route('admin.pages.destroy', $page), 'text' => 'صفحه «'.$name.'» به زباله‌دان برود؟ اگر زیرصفحه دارد حذف نمی‌شود.', 'danger' => true];
    $kids = $byParent->get($page->id, collect());
  @endphp
  <li class="adm-ptree-item" data-title="{{ mb_strtolower($name.' '.$page->slug) }}" data-status="{{ $page->status->value }}">
    <div @class(['adm-ptree-row', 'is-active' => request()->route('page')?->id === $page->id]) data-ctx="{{ json_encode($ctx, JSON_UNESCAPED_UNICODE) }}">
      @if ($kids->isNotEmpty())<button type="button" class="adm-tree-toggle" data-tree-toggle aria-label="باز/بسته"><x-admin.icon name="chevron-down" /></button>@else<span class="adm-tree-spacer"></span>@endif
      <a href="{{ route('admin.pages.edit', $page) }}" title="{{ $name }}">@if ($page->is_home)<x-admin.icon name="house" />@endif{{ $name }}@if ($page->status->value !== 'published')<small class="adm-badge adm-badge-{{ $page->status->value }}">{{ $status[$page->status->value] ?? '' }}</small>@endif</a>
      @can('pages.manage')<a class="adm-iconbtn" href="{{ route('admin.pages.layout', $page) }}" title="مدیریت چیدمان" aria-label="مدیریت چیدمان"><x-admin.icon name="layout-template" /></a>@endcan
      <button type="button" class="adm-iconbtn" data-ctx-open title="اقدامات" aria-label="اقدامات"><x-admin.icon name="ellipsis" /></button>
    </div>
    @if ($kids->isNotEmpty())@include('admin.partials.page-nodes', ['pages' => $kids])@endif
  </li>
@endforeach
</ul>
