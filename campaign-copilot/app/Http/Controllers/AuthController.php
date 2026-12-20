<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function show() { return view('login'); }

    public function login(Request $r)
    {
        $creds = $r->validate(['email' => 'required|email', 'password' => 'required']);
        if (! Auth::attempt($creds)) {
            return back()->withErrors(['email' => 'Wrong email or password.'])->onlyInput('email');
        }
        $r->session()->regenerate();

        return redirect('/');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/login');
    }
}
