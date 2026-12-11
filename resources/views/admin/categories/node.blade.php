{{--
    One level of the category tree (calls itself for the sub-categories).

    Included by : admin/categories/index and itself.  Data: categories (this level), byParent.
    data-ctx is the right-click menu (public/admin/admin.js); `delete` items ask for confirmation, then send DELETE.
--}}
<ul class="adm-tree">
@foreach ($categories as $c)
  @php
    $kids = $byParent->get($c->id, collect());
    $menu = [
      ['label' => 'ویرایش', 'icon' => 'pencil', 'href' => route('admin.categories.edit', $c)],
      ['label' => 'کپی سریع', 'icon' => 'copy', 'post' => route('admin.categories.duplicate', $c)],
      ['label' => 'دستهٔ جدید داخل این', 'icon' => 'plus', 'href' => route('admin.categories.create', ['parent' => $c->id])],
      ['label' => 'حذف', 'icon' => 'trash-2', 'danger' => true, 'delete' => route('admin.categories.destroy', $c), 'text' => 'دستهٔ «'.$c->title.'» حذف شود؟ (فقط اگر زیردسته و موردی وصل به آن نباشد)'],
    ];
  @endphp
  <li class="adm-tree-item">
    <div class="adm-tree-row" data-ctx="{{ json_encode($menu, JSON_UNESCAPED_UNICODE) }}">
      @if ($kids->isNotEmpty())<button type="button" class="adm-tree-toggle" data-tree-toggle aria-label="باز/بسته"><x-admin.icon name="chevron-down" /></button>@else<span class="adm-tree-spacer"></span>@endif
      <a class="adm-tree-title" href="{{ route('admin.categories.edit', $c) }}">{{ $c->title }}</a>
      <span class="adm-tree-meta">{{ $c->name }} · {{ $c->language }}</span>
      <span class="adm-tree-actions">
        <a class="adm-iconbtn" href="{{ route('admin.categories.create', ['parent' => $c->id]) }}" title="دستهٔ جدید داخل این" aria-label="دستهٔ جدید داخل این"><x-admin.icon name="plus" /></a>
        <a class="adm-iconbtn" href="{{ route('admin.categories.edit', $c) }}" title="ویرایش" aria-label="ویرایش"><x-admin.icon name="pencil" /></a>
        <form method="post" action="{{ route('admin.categories.duplicate', $c) }}" class="adm-inline">@csrf<button type="submit" class="adm-iconbtn" title="کپی (نسخهٔ مستقل)" aria-label="کپی"><x-admin.icon name="copy" /></button></form>
        <button type="button" class="adm-iconbtn" data-ctx-open title="بیشتر" aria-label="بیشتر"><x-admin.icon name="ellipsis" /></button>
      </span>
    </div>
    @if ($kids->isNotEmpty())@include('admin.categories.node', ['categories' => $kids])@endif
  </li>
@endforeach
</ul>
