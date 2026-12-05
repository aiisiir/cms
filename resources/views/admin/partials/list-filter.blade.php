{{--
    Search / filter / sort bar above a list (a plain GET form, works without JS).

    Included by: admin.media.index, admin.records.index, admin.pages.index.
    Optional   : $dates = true adds a from/to day range (?from, ?to).
    Needs      : $action (list URL), $filters = [name => [label => options[value => text]]], $sorts = [column => text] (null = no sorting).
    Reads the current values from the query string; calls nothing. Handled by App\Admin\ListFilter.
--}}
<form method="get" action="{{ $action }}" class="adm-card adm-filter">
  <label class="adm-field">جست‌وجو<input type="search" name="q" value="{{ request('q') }}" maxlength="100"></label>
  @foreach ($filters as $name => $filter)
    <label class="adm-field">{{ $filter['label'] }}
      <select name="{{ $name }}"><option value="">همه</option>@foreach ($filter['options'] as $value => $text)<option value="{{ $value }}" @selected(request($name) === (string) $value)>{{ $text }}</option>@endforeach</select>
    </label>
  @endforeach
  @if ($dates ?? false)
    <label class="adm-field">از تاریخ<input type="date" name="from" value="{{ request('from') }}"></label>
    <label class="adm-field">تا تاریخ<input type="date" name="to" value="{{ request('to') }}"></label>
  @endif
  @if ($sorts)
    <label class="adm-field">مرتب‌سازی
      <select name="sort">@foreach ($sorts as $col => $text)<option value="{{ $col }}" @selected(request('sort', array_key_first($sorts)) === $col)>{{ $text }}</option>@endforeach</select>
    </label>
    <label class="adm-field">ترتیب
      <select name="dir"><option value="desc" @selected(request('dir') !== 'asc')>نزولی</option><option value="asc" @selected(request('dir') === 'asc')>صعودی</option></select>
    </label>
  @endif
  <button type="submit" class="adm-btn"><x-admin.icon name="filter" />اعمال</button>
  <a href="{{ $action }}" class="adm-btn-ghost adm-btn-clear"><x-admin.icon name="filter-x" />پاک کردن</a>
</form>
