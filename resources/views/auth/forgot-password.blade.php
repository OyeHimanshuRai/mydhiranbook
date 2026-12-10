@extends('auth.base') @section('title','Reset password') @section('content')
<h1>Reset your password.</h1><p class="lede">Enter the email on your account and we will send you a link to choose a new password.</p>
<form method="post" action="{{ route('password.email') }}" data-once>@csrf
<x-site.field name="email" label="Email address" type="email" :value="old('email')" required autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" />
<x-ui.button type="submit" variant="primary" block class="auth-submit" data-busy="Sending…">Send reset link</x-ui.button></form>
<div class="auth-alt"><a href="/login">Back to sign in</a></div>
@endsection
