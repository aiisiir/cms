<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Panel sign-in and sign-out.
 *
 * Routes: routes/web.php (prefix /admin).  Renders: resources/views/admin/login.blade.php.
 * Attempts are limited by the "admin-login" rate limiter (AppServiceProvider). Wrong password, unknown
 * e-mail and inactive account all give the SAME message, so the form cannot be used to find accounts.
 */
class LoginController extends Controller
{
    public function form(): View
    {
        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        // is_active in the credentials: a deactivated account can never sign in.
        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'ایمیل یا گذرواژه درست نیست.']);
        }

        $request->session()->regenerate(); // new session id after sign-in: no session fixation
        $request->user()->forceFill(['last_login_at' => now()])->saveQuietly();
        Audit::log('user.login', $request->user());

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
