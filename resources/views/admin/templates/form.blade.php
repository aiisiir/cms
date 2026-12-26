{{--
    Create / edit a template (super admin).

    Called by : App\Http\Controllers\Admin\TemplateAdminController::create()/edit()
    Extends   : admin.layout.  Data: template, revisions, headRows (head items as panel rows), pages (for preview).  Calls: components/admin/head-items, admin/partials/{toolbar,form-foot,siblings}. Tabs: [data-tabs].
    Posts to  : admin.templates.store / .update / .destroy.  Includes: admin.partials.revisions.  Preview: admin.templates.preview.
--}}
@extends('admin.layout')
@section('title', $template->exists ? 'ویرایش قالب: '.$template->title : 'قالب جدید')
@section('aside')
@include('admin.partials.siblings', ['title' => 'قالب‌ها', 'items' => $siblings, 'current' => $template->id, 'create' => route('admin.templates.create')])
@endsection
@section('content')
@include('admin.partials.toolbar', [
  'form' => 'template-form', 'back' => route('admin.templates'),
  'duplicate' => $template->exists ? route('admin.templates.duplicate', $template) : null,
  'delete' => $template->exists ? [route('admin.templates.destroy', $template), 'قالب حذف شود؟ اگر صفحه‌ای از آن استفاده کند حذف نمی‌شود.'] : null,
])
<div class="adm-card" data-tabs>
<form method="post" id="template-form" action="{{ $template->exists ? route('admin.templates.update', $template) : route('admin.templates.store') }}" class="adm-form adm-form-wide" enctype="multipart/form-data">
  @csrf @if ($template->exists) @method('PUT') @endif
  @if (session('theme_report'))
  @php($report = session('theme_report'))
  <div class="adm-ask" role="status">
    <p><strong>زیپ استخراج شد:</strong> {{ $report['files'] }} فایل ({{ number_format($report['bytes'] / 1024) }} کیلوبایت) در <bdi dir="ltr">theme/{{ $report['folder'] }}</bdi>.@if ($report['skipped']) {{ count($report['skipped']) }} مورد استخراج نشد:@endif</p>
    @if ($report['skipped'])<ul dir="ltr">@foreach (array_slice($report['skipped'], 0, 50) as $s)<li>{{ $s['path'] }} — {{ $s['reason'] }}</li>@endforeach</ul>@endif
    @foreach ($report['warnings'] as $w)<p><strong>هشدار امنیتی:</strong> {{ $w }}</p>@endforeach
  </div>
  @endif
  @if (session('layout_ask'))
  @php($ask = session('layout_ask'))
  <div class="adm-alert" role="alert">
    @if ($ask['risky'])
    <p><strong>هشدار امنیتی:</strong> این ویژگی‌ها می‌توانند اسکریپت اجرا کنند و همان‌طور که نوشته‌اید ذخیره می‌شوند:</p>
    <ul dir="ltr">@foreach ($ask['risky'] as $r)<li>{{ $r }}</li>@endforeach</ul>
    <label class="adm-check"><input type="checkbox" name="confirm_risky" value="1"> ریسک را می‌دانم و تأیید می‌کنم</label>
    @endif
    @if ($ask['pages'])
    <p>{{ $ask['pages'] }} صفحه از این قالب استفاده می‌کنند. با ماژول‌های این چیدمان چه شود؟</p>
    @include('admin.partials.module-mode')
    @endif
    <p>بعد از انتخاب، دوباره «ذخیره» را بزنید.</p>
  </div>
  @endif
  <div class="adm-form" data-tab="اطلاعات" data-tab-icon="layout-template">
    <label class="adm-field">عنوان<input name="title" value="{{ old('title', $template->title) }}" required maxlength="255">@error('title')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نام<input name="name" value="{{ old('name', $template->name) }}" required maxlength="100">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نوع قالب
      <select name="mode" data-switch>
        <option value="body" @selected(old('mode', $template->mode ?? 'json') === 'body')>آیتم‌های سربرگ (متن قالب بدنهٔ صفحه است؛ سیستم &lt;head&gt; را از آیتم‌ها می‌سازد)</option>
        <option value="json" @selected(old('mode', $template->mode ?? 'json') === 'json')>صفحه‌ساز JSON (ردیف و ستون و ماژول‌ها را با JSON می‌نویسید؛ متن قالب خودکار ساخته می‌شود و فقط خواندنی است)</option>
        <option value="document" @selected(old('mode', $template->mode) === 'document')>قالب HTML کامل (از doctype تا &lt;/html&gt; را خودتان می‌نویسید؛ سئو، OpenGraph، CSS و JS با شما)</option>
      </select></label>
    <div class="adm-form" data-when="document">
      <label class="adm-field"><span>نام پوشهٔ متعلقات (اجباری) <button type="button" class="adm-iconbtn" data-dialog-open="adm-help-theme" aria-label="راهنمای متعلقات قالب" title="راهنما"><x-admin.icon name="info" /></button></span>
        <input name="theme_name" value="{{ old('theme_name', $template->theme_name) }}" maxlength="{{ \App\Services\ThemeFolders::MAX_NAME }}" dir="ltr" autocomplete="off" spellcheck="false" data-theme-name data-url="{{ route('admin.templates.theme-name') }}" data-except="{{ $template->id }}">
        <span class="adm-hint" data-theme-msg role="status"></span>
        @error('theme_name')<span class="adm-error">{{ $message }}</span>@enderror</label>
      <label class="adm-check" data-theme-share hidden><input type="checkbox" name="share_theme" value="1" @checked(old('share_theme'))> اشتراک: این نام برای قالب دیگری انتخاب شده؛ این قالب هم به همان پوشه (و همان فایل‌ها) اشاره کند</label>
      <label class="adm-field">زیپ متعلقات (اختیاری؛ تصویر، css، js، فونت، ویدیو)
        <input type="file" name="theme_zip" accept=".zip,application/zip" data-theme-zip>
        <span class="adm-hint">فایل‌ها باید مستقیم در ریشهٔ زیپ باشند (نه داخل یک پوشهٔ اضافه). در HTML با آدرس <bdi dir="ltr">/theme/{{ $template->theme_name ?: 'نام' }}/…</bdi> صدایشان کنید.@if (! $themeLimits['zip']) <strong>افزونهٔ zip روی این سرور فعال نیست.</strong>@endif</span>
        @error('theme_zip')<span class="adm-error">{{ $message }}</span>@enderror</label>
      <fieldset class="adm-field" data-theme-zipmode hidden>
        <legend>پوشه از قبل فایل دارد؛ با زیپ جدید چه شود؟</legend>
        <label class="adm-check"><input type="radio" name="zip_mode" value="merge" @checked(old('zip_mode') === 'merge')> ادغام: فایل‌های هم‌نام بازنویسی شوند و بقیهٔ فایل‌های قبلی بمانند</label>
        <label class="adm-check"><input type="radio" name="zip_mode" value="replace" @checked(old('zip_mode') === 'replace')> جایگزینی: همهٔ فایل‌های قبلی حذف شوند و فقط زیپ جدید بماند</label>
        <label class="adm-check"><input type="radio" name="zip_mode" value="add" @checked(old('zip_mode') === 'add')> فقط افزودن: فایل‌های موجود دست نخورند و فقط فایل‌های تازهٔ زیپ اضافه شوند</label>
        @error('zip_mode')<span class="adm-error">{{ $message }}</span>@enderror
      </fieldset>
      <div class="adm-upload" data-upload hidden role="status"><progress max="100" value="0"></progress><span data-upload-text></span><button type="button" class="adm-btn adm-btn-quiet" data-upload-cancel>لغو بارگذاری</button></div>
    </div>
    <label class="adm-field" data-when="json"><span>JSON صفحه‌ساز <button type="button" class="adm-iconbtn" data-dialog-open="adm-help-json" aria-label="راهنمای JSON" title="راهنما"><x-admin.icon name="info" /></button></span>
      <textarea name="layout" class="adm-code" rows="14" dir="ltr">{{ old('layout', $template->layout ? json_encode($template->layout, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : \App\Support\TemplateLayout::starterJson()) }}</textarea>@error('layout')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-check" data-when="json"><input type="checkbox" name="layout_css" value="1" @checked(old('layout_css', $template->layout_css ?? true))> CSS ستون‌بندی خودکار اضافه شود (اگر در تنظیمات سایت هم روشن باشد)</label>
    @include('admin.partials.font-select', ['selected' => old('fonts', $template->fonts ?? [])])
    <label class="adm-check"><input type="checkbox" name="inline_events" value="1" @checked(old('inline_events', $template->inline_events)) data-danger="هشدار امنیتی: با این گزینه ویژگی‌هایی مثل onclick داخل HTML صفحه‌ها اجرا می‌شوند. اگر محتوای مخرب (مثلاً از یک رکورد یا فایل دستکاری‌شده) وارد صفحه شود، می‌تواند کد اجرا کند و حمله‌ی XSS ممکن می‌شود. فقط وقتی روشنش کنید که قالب شما واقعاً به آن نیاز دارد و همهٔ کدهایش را خودتان بررسی کرده‌اید. این کار خطرناک است و مسئولیتش با شماست. ادامه می‌دهید؟" data-danger-confirm="confirm_inline_events"> اجازهٔ رویدادهای درون‌خطی (onclick، onload و …) در صفحه‌های این قالب (خطرناک؛ پیش‌فرض خاموش)</label>
    <input type="hidden" name="confirm_inline_events" value="0">
    @error('inline_events')<span class="adm-error">{{ $message }}</span>@enderror
    <label class="adm-field"><span>متن قالب <button type="button" class="adm-iconbtn" data-dialog-open="adm-help-html" aria-label="راهنمای متن قالب" title="راهنما"><x-admin.icon name="info" /></button></span><textarea name="html" class="adm-code" rows="14" data-readonly-when="json">{{ old('html', $template->html) }}</textarea>@error('html')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label data-hide-when="document" class="adm-check"><input type="checkbox" name="css_enabled" value="1" @checked(old('css_enabled', $template->css_enabled ?? true))> چاپ CSS قالب</label>
    <label data-hide-when="document" class="adm-field">CSS<textarea name="css" class="adm-code">{{ old('css', $template->css) }}</textarea></label>
    <label data-hide-when="document" class="adm-check"><input type="checkbox" name="js_enabled" value="1" @checked(old('js_enabled', $template->js_enabled ?? true))> چاپ JS قالب</label>
    <label data-hide-when="document" class="adm-field">JS<textarea name="js" class="adm-code">{{ old('js', $template->js) }}</textarea></label>
  </div>
  <div class="adm-form" data-tab="آیتم‌های سربرگ" data-tab-icon="globe">
    <p>صفحه می‌تواند آیتم هم‌هویت را override کند؛ title اولویت اول عنوان است.</p>
    <x-admin.head-items name="head_items" :rows="$headRows" :tags="App\Support\TemplateHead::tags(false)" />
    @error('head_items')<span class="adm-error">{{ $message }}</span>@enderror
  </div>
  @include('admin.partials.form-foot', ['back' => route('admin.templates')])
</form>
@if ($template->exists)
<div data-tab="پیش‌نمایش" data-tab-icon="eye">
  <form method="get" action="{{ route('admin.templates.preview', $template) }}" target="_blank" class="adm-filter">
    <label class="adm-field">پیش‌نمایش نسخهٔ ذخیره‌شده با محتوای صفحهٔ
      <select name="page"><option value="">(بدون صفحه — بخش‌های خالی)</option>@foreach ($pages as $p)<option value="{{ $p->id }}">{{ $p->title ?: $p->name }}</option>@endforeach</select></label>
    <button type="submit" class="adm-btn"><x-admin.icon name="eye" />پیش‌نمایش</button>
  </form>
</div>
<div data-tab="نسخه‌ها" data-tab-icon="history">
  @include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.templates.restore', 'item' => $template])
</div>
@endif
</div>
<dialog class="adm-dialog" id="adm-help-json" aria-label="راهنمای JSON">
  <div class="adm-dialog-box">
    <p>هر ردیف (<bdi dir="ltr">rows</bdi>) ستون‌هایی (<bdi dir="ltr">columns</bdi>) دارد. ردیف و ستون می‌توانند <bdi dir="ltr">tag</bdi> (فقط div، section، main، header، footer، nav، article، aside، ul، li؛ پیش‌فرض div) و <bdi dir="ltr">attrs</bdi> داشته باشند.</p>
    <p>ستون: <bdi dir="ltr">width</bdi> از ۱ تا ۱۲، <bdi dir="ltr">part</bdi> (نام بخش) و <bdi dir="ltr">modules</bdi> (آرایهٔ نوع ماژول‌ها). همهٔ کلیدها اختیاری‌اند. اگر خالی بگذارید، چیدمان پیش‌فرض (سربرگ، محتوا، پانویس) استفاده می‌شود.</p>
    <div class="adm-actions"><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
  </div>
</dialog>
<dialog class="adm-dialog" id="adm-help-html" aria-label="راهنمای متن قالب">
  <div class="adm-dialog-box">
    <p>متن قالب همان HTML صفحه است. هر جا بنویسید <bdi dir="ltr">[{PART_name}]</bdi>، ماژول‌های بخشی به نام <bdi dir="ltr">name</bdi> همان‌جا چاپ می‌شوند. <bdi dir="ltr">[{PART_content}]</bdi> محتوای خود صفحه است.</p>
    <p>در نوع «صفحه‌ساز JSON» این متن از روی JSON ساخته می‌شود و فقط خواندنی است. در «آیتم‌های سربرگ» متن، بدنهٔ صفحه است و سیستم <bdi dir="ltr">&lt;head&gt;</bdi> را می‌سازد. در «قالب HTML کامل» از doctype تا <bdi dir="ltr">&lt;/html&gt;</bdi> با شماست و فقط CSS/JS نمای ماژول‌ها به سند اضافه می‌شود.</p>
    <div class="adm-actions"><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
  </div>
</dialog>
<dialog class="adm-dialog" id="adm-help-theme" aria-label="راهنمای متعلقات قالب">
  <div class="adm-dialog-box">
    <p><strong>نام پوشه:</strong> فقط حروف کوچک انگلیسی، عدد، خط تیره و آندرلاین؛ دو خط تیره پشت‌سر هم ممنوع است (برای علامت زباله‌دان کنار گذاشته شده). مثال: <bdi dir="ltr">expo-2026</bdi>. تکراری‌نبودن همین‌جا هنگام تایپ بررسی می‌شود و هنگام ذخیره دوباره.</p>
    <p><strong>آدرس‌ها:</strong> فایل‌ها در <bdi dir="ltr">theme/نام</bdi> قرار می‌گیرند. در HTML حتماً با اسلش اول بنویسید: <bdi dir="ltr">&lt;link rel="stylesheet" href="/theme/expo-2026/css/app.css?v=2"&gt;</bdi> (بدون اسلش، در صفحه‌های زیرمسیر خراب می‌شود). برای دیدن فایل جدید به‌جای کش قدیمی، شماره <bdi dir="ltr">?v=</bdi> را عوض کنید. کدهای قالب شما را سیستم تغییر نمی‌دهد.</p>
    <p><strong>زیپ:</strong> فقط پسوندهای مجاز استخراج می‌شوند و محتوای واقعی فایل بررسی می‌شود؛ مورد رد‌شده با دلیلش نشان داده و ثبت می‌شود. فهرست مجاز و سیاه و سقف‌ها در «تنظیمات سایت ← آپلود زیپ قالب» است. اسکریپت از CDN خارجی و iframe بیرونی با سیاست امنیتی سایت بسته است؛ فایل را در زیپ بگذارید.</p>
    <p><strong>اشتراک:</strong> چند قالب می‌توانند به یک پوشه اشاره کنند. تا وقتی قالب دیگری (یا آدرس <bdi dir="ltr">theme/نام/</bdi> در قالب، نما یا صفحه‌ای) از پوشه استفاده کند، پاک نمی‌شود.</p>
    <p><strong>حذف:</strong> با حذف قالب، اگر کس دیگری از پوشه استفاده نکند، نام پوشه و قالب به <bdi dir="ltr">نام--orphan</bdi> تغییر می‌کند و هر دو {{ config('cms.trash_days') }} روز در زباله‌دان می‌مانند، بعد پاک می‌شوند. با بازگردانی، اگر نام قبلی آزاد باشد خودکار برمی‌گردد وگرنه با همان نام orphan می‌ماند و خودتان اصلاحش می‌کنید.</p>
    <p><strong>تغییر نام:</strong> اگر نام را عوض کنید و قالب دیگری از پوشهٔ قبلی استفاده نکند، فقط نام پوشه عوض می‌شود؛ آدرس‌های داخل کدتان را خودتان اصلاح کنید.</p>
    <div class="adm-actions"><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
  </div>
</dialog>
@endsection
