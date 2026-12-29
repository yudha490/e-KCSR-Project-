<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\BreakGlassLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function show()
    {
        if (Auth::check()) return redirect()->to(Auth::user()->homeUrl());
        return view('auth.login');
    }

    /** Break-glass sign-in only. SSO is shown on the page but disabled. */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $credentials = [
            'email' => trim($data['email']),
            'password' => $data['password'],
            'is_active' => true,
            'is_break_glass' => true,
        ];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            BreakGlassLog::create([
                'email' => $credentials['email'],
                'action' => 'login_failed',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'These credentials do not match a break-glass account.']);
        }

        $request->session()->regenerate();
        $user = Auth::user();
        $user->forceFill(['last_login' => now()])->save();

        BreakGlassLog::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'action' => 'login',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        // straight to the role's home: routing via "/" first cost an extra
        // round trip for nothing (that hop only redirected again)
        return redirect()->intended($user->homeUrl());
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user) {
            BreakGlassLog::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'action' => 'logout',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
