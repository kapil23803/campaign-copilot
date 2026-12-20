<!doctype html>
<html><head><meta charset="utf-8"><title>Campaign Copilot - Login</title>
<style>body{font:15px system-ui;background:#f4f5f7;display:grid;place-items:center;height:100vh;margin:0}
form{background:#fff;padding:28px;border-radius:10px;width:300px;box-shadow:0 2px 12px #0001}
input,button{width:100%;padding:9px;margin:6px 0;box-sizing:border-box}button{background:#2b59ff;color:#fff;border:0;border-radius:6px}
.err{color:#c00;font-size:13px}</style></head><body>
<form method="post" action="/login">@csrf
<h3>Campaign Copilot</h3>
<input name="email" type="email" placeholder="Email" value="{{ old('email') }}" required>
<input name="password" type="password" placeholder="Password" required>
@error('email')<div class="err">{{ $message }}</div>@enderror
<button>Sign in</button>
</form></body></html>
