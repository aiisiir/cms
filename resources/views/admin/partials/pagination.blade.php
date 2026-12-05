{{--
    Panel pagination (replaces Laravel's default view for every ->links() call).

    Registered in : App\Providers\AppServiceProvider::boot() (Paginator::defaultView).
    Data          : $paginator, $elements (supplied by Laravel). Styled by .adm-pager in public/admin/admin.css.
--}}
@if ($paginator->hasPages())
<nav class="adm-pager" aria-label="صفحه‌بندی">
  @if ($paginator->onFirstPage())<span class="adm-iconbtn" aria-disabled="true"><x-admin.icon name="chevron-right" /></span>
  @else<a class="adm-iconbtn" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="قبلی"><x-admin.icon name="chevron-right" /></a>@endif
  @foreach ($elements as $element)
    @if (is_string($element))<span class="adm-pager-gap">{{ $element }}</span>@endif
    @if (is_array($element))
      @foreach ($element as $page => $url)
        @if ($page === $paginator->currentPage())<span class="adm-pager-page is-current" aria-current="page">{{ $page }}</span>
        @else<a class="adm-pager-page" href="{{ $url }}">{{ $page }}</a>@endif
      @endforeach
    @endif
  @endforeach
  @if ($paginator->hasMorePages())<a class="adm-iconbtn" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="بعدی"><x-admin.icon name="chevron-left" /></a>
  @else<span class="adm-iconbtn" aria-disabled="true"><x-admin.icon name="chevron-left" /></span>@endif
</nav>
@endif
