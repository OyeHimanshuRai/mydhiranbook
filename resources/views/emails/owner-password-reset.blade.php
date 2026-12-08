<!doctype html>
<html><body style="margin:0;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#0f172a">
<div style="max-width:520px;margin:24px auto;background:#fff;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden">
  <div style="background:#7a1a1d;padding:24px 32px;color:#fff;font-size:20px;font-weight:800">MyDhiranBook</div>
  <div style="padding:28px 32px">
    <p style="font-size:16px;margin:0 0 12px">The password of the owner login for <strong>{{ $shopName }}</strong> was reset by a MyDhiranBook administrator on {{ $when }}.</p>
    <p style="font-size:14px;color:#334155">You were signed out everywhere. Your administrator will give you the new password; after you sign in, change it from your account.</p>
    <p style="font-size:14px;color:#334155"><strong>Did not ask for this?</strong> Write to us from the contact page straight away, and do not share your password with anyone.</p>
    <p><a href="{{ url('/login') }}" style="display:inline-block;background:#7a1a1d;color:#fff;text-decoration:none;padding:10px 18px;border-radius:6px;font-weight:700">Sign in</a></p>
  </div>
</div>
</body></html>
