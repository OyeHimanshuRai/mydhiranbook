@extends('site.layout')
@section('bodyclass', 'auth site-public-auth')
@section('shell')
@include('site._header')
<main id="main" class="public-auth-layout">
    <aside class="auth-brand">
        <div><h2>A clear book.<br>A confident day.</h2><p>Borrowers, pledges and repayments. Every detail, in its place.</p></div>
        <figure class="auth-product"><img src="/images/landing/dhiran-active-loan.jpg" alt="An active loan with a fictional borrower and repayment actions. Synthetic demonstration data." width="1280" height="720"><figcaption>Your independent pledge book</figcaption></figure>
    </aside>
    <div class="auth-main"><div class="auth-card">@if(session('success'))<div class="ui-notice ui-notice--success" role="status">{{ session('success') }}</div>@endif @yield('content')</div></div>
</main>
@include('site._footer', ['siteCss' => true, 'publicFooter' => true])
@endsection
