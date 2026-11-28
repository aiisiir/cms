{{--
    Dashboard.

    Called by : App\Http\Controllers\Admin\DashboardController
    Extends   : admin.layout.  Data: counts (pages, records, modules, media), errors24h (null unless super admin).
--}}
@extends('admin.layout')
@section('title', 'پیشخوان')
@section('content')
<ul class="adm-stats">
  <li class="adm-card"><span class="adm-stat-n">{{ $counts['pages'] }}</span> صفحه</li>
  <li class="adm-card"><span class="adm-stat-n">{{ $counts['records'] }}</span> رکورد</li>
  <li class="adm-card"><span class="adm-stat-n">{{ $counts['modules'] }}</span> ماژول</li>
  <li class="adm-card"><span class="adm-stat-n">{{ $counts['media'] }}</span> فایل</li>
  @if ($errors24h !== null)<li class="adm-card"><span class="adm-stat-n">{{ $errors24h }}</span> خطای سرور در ۲۴ ساعت گذشته</li>@endif
</ul>
@endsection
