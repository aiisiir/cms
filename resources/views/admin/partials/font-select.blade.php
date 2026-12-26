{{-- The site's uploaded fonts as checkboxes: the template / page prints @font-face only for the ones ticked. Data: selected (list of family names). --}}
@php($families = \App\Models\Site::query()->find(\App\Models\Site::defaultId())?->fontFamilies() ?? [])
@if ($families)
  <fieldset class="adm-field"><legend>فونت‌های این بخش</legend>
    @foreach ($families as $family)
      <label class="adm-check"><input type="checkbox" name="fonts[]" value="{{ $family }}" @checked(in_array($family, (array) $selected, true))> <bdi dir="ltr">{{ $family }}</bdi></label>
    @endforeach
  </fieldset>
@endif
