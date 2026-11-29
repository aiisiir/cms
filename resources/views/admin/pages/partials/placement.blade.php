{{--
    One module slot on the layout screen.

    Included by : admin/pages/layout.blade.php (inside each part and in the "ناپیدا" block)
    Data        : item (App\Admin\PageLayout item), page, hidden (true inside the "ناپیدا" block), partKeys (hidden slots only)
    Calls       : nothing. Forms post to admin.pages.layout.destroy / .move.
--}}
<li class="adm-slot @if ($hidden) adm-is-hidden @endif @if (! $item['enabled']) adm-is-disabled @endif" data-placement="{{ $item['id'] }}" @unless ($hidden) draggable="true" @endunless>
  <span class="adm-slot-title">{{ $item['title'] }}</span>
  <span class="adm-badge">{{ $item['type'] }}</span>
  <span class="adm-badge" dir="ltr">#{{ $item['module_id'] }}</span>
  @if ($hidden)<span class="adm-badge adm-badge-hidden">ناپیدا</span>@endif
  @unless ($item['enabled'])<span class="adm-badge adm-badge-disabled">غیرفعال</span>@endunless
  <button type="button" class="adm-btn adm-btn-quiet" data-copy="{{ $item['shortcode'] }}" title="کپی کد ماژول">کپی کد {{ $item['shortcode'] }}</button>
  <form method="post" action="{{ route('admin.pages.layout.destroy', [$page, $item['id']]) }}" class="adm-inline">
    @csrf @method('DELETE')
    <button type="submit" class="adm-btn adm-btn-quiet">برداشتن</button>
  </form>
  @if ($hidden)
    <form method="post" action="{{ route('admin.pages.layout.move', [$page, $item['id']]) }}" class="adm-inline">
      @csrf
      <select name="part_key" required aria-label="انتقال به بخش">@foreach ($partKeys as $key)<option value="{{ $key }}">{{ $key }}</option>@endforeach</select>
      <button type="submit" class="adm-btn adm-btn-quiet">انتقال</button>
    </form>
  @endif
</li>
