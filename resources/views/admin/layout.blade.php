{{--
    Panel shell: header, navigation, flash area, content slot.

    Extended by : admin/dashboard, admin/pages/index (and every later panel screen) with @extends('admin.layout').
    Calls       : public/admin/admin.js (small enhancements, loaded for every screen); no partials. Styles: public/admin/admin.css (design tokens only, no inline style).
    Sections    : title (browser title), content.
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
<script src="/admin/admin.js" defer></script>
<script src="/admin/editor.js" defer></script>
</head>
<body class="adm">
<header class="adm-bar">
  <strong class="adm-brand">پنل مدیریت</strong>
  <nav class="adm-nav" aria-label="منوی اصلی">
    <a href="{{ route('admin.dashboard') }}" @class(['is-current' => request()->routeIs('admin.dashboard')])>پیشخوان</a>
    @can('records.manage')@foreach (\App\Modules\ModuleRegistry::all() as $t)<a href="{{ route('admin.records', $t->key) }}" @class(['is-current' => request()->routeIs('admin.records*') && (request()->route('type') ?? request()->route('record')?->type) === $t->key])>{{ $t->label }}</a>@endforeach @endcan
    @can('media.manage')<a href="{{ route('admin.media') }}" @class(['is-current' => request()->routeIs('admin.media*')])>رسانه</a>@endcan
    @can('pages.manage')<a href="{{ route('admin.pages') }}" @class(['is-current' => request()->routeIs('admin.pages')])>صفحه‌ها</a>@endcan
    @can('categories.manage')<a href="{{ route('admin.categories') }}" @class(['is-current' => request()->routeIs('admin.categories*')])>دسته‌ها</a>@endcan
    @can('users.manage')<a href="{{ route('admin.users') }}" @class(['is-current' => request()->routeIs('admin.users*')])>کاربران</a>@endcan
    @can('roles.manage')<a href="{{ route('admin.roles') }}" @class(['is-current' => request()->routeIs('admin.roles*')])>نقش‌ها</a>@endcan
    @can('modules.manage')<a href="{{ route('admin.modules') }}" @class(['is-current' => request()->routeIs('admin.modules*')])>ماژول‌ها</a>@endcan
    @can('templates.manage')<a href="{{ route('admin.templates') }}" @class(['is-current' => request()->routeIs('admin.templates*')])>قالب‌ها</a>@endcan
    @can('views.manage')<a href="{{ route('admin.views') }}" @class(['is-current' => request()->routeIs('admin.views*')])>نماها</a>@endcan
    @can('diagnostics.view')<a href="{{ route('admin.errors') }}" @class(['is-current' => request()->routeIs('admin.errors*')])>خطاها</a>@endcan
    <a href="{{ route('admin.trash') }}" @class(['is-current' => request()->routeIs('admin.trash')])>زباله‌دان</a>
  </nav>
  <form method="post" action="{{ route('admin.logout') }}" class="adm-user">
    @csrf
    <span>{{ auth()->user()->name }}</span>
    <button type="submit" class="adm-btn adm-btn-quiet">خروج</button>
  </form>
</header>
<main class="adm-main">
  <h1 class="adm-title">@yield('title')</h1>
  @yield('content')
</main>
</body>
</html>
