{{--
    The site's fonts: upload a font file, it becomes usable by its family name in every template (the CMS prints the @font-face rules).

    Called by : App\Http\Controllers\Admin\FontController::index()
    Extends   : admin.layout.  Data: fonts (id, family, weight, style, file), weights.
    Posts to  : admin.fonts.store (multipart), admin.fonts.destroy.
--}}
@extends('admin.layout')
@section('title', 'فونت‌ها')
@section('content')
<div class="adm-card">
  <p class="adm-hint">فایل فونت را اینجا بارگذاری کنید سپس در فرم قالب یا صفحه همان فونت را تیک بزنید و در CSS فقط نام آن را بنویسید، مثلاً <bdi dir="ltr"><code>font-family: 'Vazirmatn', sans-serif;</code></bdi>. فقط فونت‌های تیک‌خوردهٔ هر قالب/صفحه چاپ می‌شوند. فونت از خود سایت بارگذاری می‌شود (سریع‌تر و بدون وابستگی به سرویس خارجی). فرمت پیشنهادی woff2 است.</p>
  <form method="post" action="{{ route('admin.fonts.store') }}" enctype="multipart/form-data" class="adm-form">
    @csrf
    <div class="adm-row">
      <label class="adm-field">نام خانواده (انگلیسی)<input name="family" value="{{ old('family') }}" maxlength="40" dir="ltr" required placeholder="Vazirmatn">@error('family')<span class="adm-error">{{ $message }}</span>@enderror</label>
      <label class="adm-field">ضخامت<select name="weight">@foreach ($weights as $w)<option value="{{ $w }}" @selected((int) old('weight', 400) === $w)>{{ $w }}</option>@endforeach</select></label>
      <label class="adm-field">حالت<select name="style"><option value="normal">معمولی</option><option value="italic" @selected(old('style') === 'italic')>کج (italic)</option></select></label>
      <label class="adm-field">فایل (woff2، woff، ttf، otf؛ تا ۳ مگابایت)<input type="file" name="font" accept=".woff2,.woff,.ttf,.otf" required>@error('font')<span class="adm-error">{{ $message }}</span>@enderror</label>
    </div>
    <div class="adm-actions"><button type="submit" class="adm-btn"><x-admin.icon name="upload" />بارگذاری</button></div>
  </form>
</div>
@if ($fonts)
<div class="adm-card">
  <table class="adm-table">
    <thead><tr><th>خانواده</th><th>ضخامت</th><th>حالت</th><th>فایل</th><th></th></tr></thead>
    <tbody>
    @foreach ($fonts as $f)
      <tr>
        <td dir="ltr">{{ $f['family'] }}</td><td>{{ $f['weight'] }}</td><td>{{ $f['style'] === 'italic' ? 'کج' : 'معمولی' }}</td><td dir="ltr"><code>/fonts/{{ $f['file'] }}</code></td>
        <td><form method="post" action="{{ route('admin.fonts.destroy', $f['id']) }}">@csrf @method('DELETE')<button type="submit" class="adm-iconbtn is-danger" data-confirm="فونت «{{ $f['family'] }} {{ $f['weight'] }}» حذف شود؟ قالب‌هایی که از آن استفاده می‌کنند فونت جایگزین نشان می‌دهند." title="حذف" aria-label="حذف"><x-admin.icon name="trash-2" /></button></form></td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
@endif
@endsection
