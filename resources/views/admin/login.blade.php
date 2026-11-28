{{--
    Sign-in form (the only panel screen without the shell).

    Called by : App\Http\Controllers\Admin\LoginController::form()
    Posts to  : admin.login (LoginController::store). Calls: nothing.
--}}
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>ورود · پنل مدیریت</title>
<link rel="stylesheet" href="/admin/admin.css">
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
    <input type="password" name="password" required autocomplete="current-password" dir="ltr">
  </label>
  <button type="submit" class="adm-btn">ورود</button>
</form>
</body>
</html>
