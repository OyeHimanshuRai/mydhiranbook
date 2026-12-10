@extends('auth.base') @section('title','Shop sign in') @section('content')
<h1>Open your book.</h1><p class="lede">Sign in to your shop account.</p>
<form method="post" action="/login" data-once>@csrf
<x-site.field name="email" label="Email or mobile number" type="text" :value="old('email')" required autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" class="kc-size-lg" />
<x-site.field name="password" label="Password" password required autocomplete="current-password"><x-slot:aside><a href="{{ route('password.request') }}" class="ui-link">Forgot password?</a></x-slot:aside></x-site.field>
<p class="ui-hint" data-caps hidden aria-live="polite">Caps Lock is on.</p>
<x-ui.button type="submit" variant="primary" block class="auth-submit" data-busy="Signing in…">Sign in</x-ui.button></form>
<div class="auth-alt"><span>New to MyDhiranBook?</span><x-ui.button href="/register" block>Create your account</x-ui.button></div>
@endsection
