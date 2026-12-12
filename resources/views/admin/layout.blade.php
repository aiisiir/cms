{{--
    Panel shell: right-hand side menu (grouped, collapsible), top bar, flash area, content slot.

    Extended by : admin/dashboard, admin/pages/index (and every later panel screen) with @extends('admin.layout').
    Calls       : App\Admin\Navigation (the menu), <x-admin.icon>, public/admin/admin.js (small enhancements, loaded for every screen); no partials. Styles: public/admin/admin.css (design tokens only, no inline style).
    Sections    : title (browser title), content, aside (optional list of similar items beside a form).
    The sign-out button is a POST form with @csrf: a link could be triggered from another site.
--}}
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title') · پنل مدیریت</title>
<link rel="stylesheet" href="/admin/admin.css">
@if (is_file(public_path('admin/vendor/jodit/jodit.min.js')))
<link rel="stylesheet" href="/admin/vendor/jodit/jodit.min.css">
<script src="/admin/vendor/jodit/jodit.min.js" defer></script>
@endif
<script src="/admin/shell-init.js"></script>
<script src="/admin/admin.js" defer></script>
<script src="/admin/editor.js" defer></script>
</head>
<body class="adm @if (request()->boolean('embed')) adm-embed @endif">
@php($menu = \App\Admin\Navigation::menu())
<div class="adm-shell" data-shell>
  <aside class="adm-side" id="adm-side" aria-label="منوی اصلی">
    <div class="adm-side-head">
      <strong class="adm-brand">پنل مدیریت</strong>
      <button type="button" class="adm-iconbtn adm-collapse" data-collapse aria-label="جمع/باز کردن منو" title="جمع/باز کردن منو"><x-admin.icon name="panel-right-close" /></button>
    </div>
    <nav class="adm-nav">
    @foreach ($menu as $entry)
      @isset ($entry['pages'])
      @include('admin.partials.page-tree', ['entry' => $entry])
      @elseif (isset ($entry['items']))
      <div class="adm-group @if ($entry['current']) is-open @endif" data-group>
        <button type="button" class="adm-group-head" data-group-toggle aria-expanded="{{ $entry['current'] ? 'true' : 'false' }}" title="{{ $entry['label'] }}"><x-admin.icon :name="$entry['icon']" /><span class="adm-label">{{ $entry['label'] }}</span><x-admin.icon name="chevron-down" /></button>
        <div class="adm-group-body">
        @foreach ($entry['items'] as $item)
          <a href="{{ $item['url'] }}" title="{{ $item['label'] }}" @class(['is-current' => $item['current']])><x-admin.icon :name="$item['icon']" /><span class="adm-label">{{ $item['label'] }}</span></a>
        @endforeach
        </div>
      </div>
      @else
      <a class="adm-top-link" href="{{ $entry['url'] }}" title="{{ $entry['label'] }}" @class(['is-current' => \App\Admin\Navigation::isCurrent($entry)])><x-admin.icon :name="$entry['icon']" /><span class="adm-label">{{ $entry['label'] }}</span></a>
      @endisset
    @endforeach
    </nav>
  </aside>
  <div class="adm-body">
    <header class="adm-bar">
      <button type="button" class="adm-iconbtn adm-menu-btn" data-menu-open aria-label="باز کردن منو" aria-controls="adm-side"><x-admin.icon name="menu" /></button>
      <a class="adm-bar-link" href="/" target="_blank" rel="noopener"><x-admin.icon name="external-link" /><span>مشاهدهٔ سایت</span></a>
      <button type="button" class="adm-iconbtn" data-theme-toggle aria-label="تم روشن/تیره" title="تم روشن/تیره"><x-admin.icon name="moon" /></button>
      <form method="post" action="{{ route('admin.logout') }}" class="adm-user">
        @csrf
        <x-admin.icon name="user" /><span>{{ auth()->user()->name }}</span>
        <button type="submit" class="adm-btn adm-btn-quiet"><x-admin.icon name="log-out" />خروج</button>
      </form>
    </header>
    <main class="adm-main">
      <h1 class="adm-title">@yield('title')</h1>
      @if ($errors->any())
        <div class="adm-alert" role="alert"><strong><x-admin.icon name="triangle-alert" />فرم ذخیره نشد؛ این موارد را اصلاح کنید:</strong>
          <ul>@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
      @endif
      @hasSection ('aside')
      <div class="adm-split"><div class="adm-split-main">@yield('content')</div><aside class="adm-split-aside" aria-label="موارد مشابه">@yield('aside')</aside></div>
      @else
      @yield('content')
      @endif
    </main>
  </div>
  <div class="adm-scrim" data-menu-close hidden></div>
</div>
@if (session('status'))
<div class="adm-toast" role="status" data-toast><x-admin.icon name="circle-check" /><span>{{ session('status') }}</span>@if (session('created'))<a class="adm-btn-ghost" href="{{ session('created') }}"><x-admin.icon name="pencil" />ویرایش</a>@endif<button type="button" class="adm-iconbtn" data-toast-close aria-label="بستن"><x-admin.icon name="x" /></button></div>
@endif
<div class="adm-loader" data-loader hidden role="status" aria-label="در حال انجام"><i></i></div>
@if ($pagesEntry = collect($menu)->firstWhere('pages'))@include('admin.pages.transfer', ['targets' => $pagesEntry['pages']])@endif
<dialog class="adm-dialog" id="adm-confirm" aria-labelledby="adm-confirm-title">
  <form method="dialog" class="adm-dialog-box">
    <h2 id="adm-confirm-title" class="adm-part-title">تأیید</h2>
    <p data-confirm-text></p>
    <div class="adm-actions"><button type="submit" value="ok" class="adm-btn adm-btn-danger">بله، انجام شود</button><button type="submit" value="cancel" class="adm-btn adm-btn-quiet">انصراف</button></div>
  </form>
</dialog>
@unless (request()->boolean('embed'))
<dialog class="adm-dialog adm-embed-dialog" id="adm-embed" aria-label="ویرایش سریع">
  <div class="adm-dialog-box">
    <div class="adm-actions"><strong data-embed-title></strong><button type="button" class="adm-iconbtn" data-embed-close aria-label="بستن"><x-admin.icon name="x" /></button></div>
    <iframe title="ویرایش سریع" src="about:blank"></iframe>
  </div>
</dialog>
@endunless
@stack('scripts')
</body>
</html>
