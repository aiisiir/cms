{{--
    Sign-in form (the only panel screen without the shell).

    Called by : App\Http\Controllers\Admin\LoginController::form()
    Posts to  : admin.login (LoginController::store). Calls: public/admin/admin.js (show/hide password), <x-admin.icon>.
--}}
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>ورود · پنل مدیریت</title>
<link rel="stylesheet" href="/admin/admin.css">
<script src="/admin/shell-init.js"></script>
</head>
<body class="adm adm-center">
<form method="post" action="{{ route('admin.login') }}" class="adm-card adm-login">
  @csrf
  <h1 class="adm-title">ورود به پنل</h1>
  @error('email')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
  <label class="adm-field">ایمیل
    <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" dir="ltr">
  </label>
  <label class="adm-field">گذرواژه
    <span class="adm-reveal"><button type="button" class="adm-iconbtn" data-reveal="login-password" aria-label="نمایش گذرواژه" aria-pressed="false"><x-admin.icon name="eye" /></button><input id="login-password" type="password" name="password" required autocomplete="current-password" dir="ltr"></span>
  </label>
  <label class="adm-check"><input type="checkbox" name="remember" value="1"> مرا به خاطر بسپار</label>
  <button type="submit" class="adm-btn"><x-admin.icon name="log-in" />ورود</button>
</form>
<script src="/admin/admin.js" defer></script>
</body>
</html>
