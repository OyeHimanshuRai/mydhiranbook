@extends('site.layout')
@section('title', 'Contact')
@section('bodyclass', 'public-contact')
@section('description', 'Contact MyDhiranBook about shop approval, account access or your pledge-loan records.')

@section('content')
<section class="public-page-hero">
    <div class="public-in public-contact-intro">
        <div class="public-intro-copy">
            <h1>Contact <span>us.</span></h1>
            <p class="lp-lead">
                Questions about your shop access, onboarding, or your data? Write to us by email and we will reply directly.
            </p>
        </div>

        <div class="public-contact-address">
            <x-icon name="mail" size="32" />
            <dl>
                <div>
                    <dt>Support email</dt>
                    <dd>
                        @if(config('business.email'))
                            <a href="mailto:{{ config('business.email') }}"><x-site.biz key="email"/></a>
                        @else
                            <x-site.biz key="email"/>
                        @endif
                    </dd>
                </div>
            </dl>
            <p>Questions about your shop access, onboarding, or your data.</p>
        </div>
    </div>
</section>
<section class="public-contact-help" aria-labelledby="public-help-heading">
    <div class="public-in"><h2 id="public-help-heading">A good place to start.</h2>
        <div class="public-help-links">
            <a href="/pricing"><span><strong>Shop access &amp; approval</strong><span>Understand your access term and how to open your shop.</span></span><x-icon name="arrow-right" size="22" /></a>
            <a href="/forgot-password"><span><strong>Need to reset your password?</strong><span>Send a reset link to your account email.</span></span><x-icon name="arrow-right" size="22" /></a>
            <a href="/privacy"><span><strong>Your records &amp; privacy</strong><span>Read how your shop’s information is handled.</span></span><x-icon name="arrow-right" size="22" /></a>
        </div>
    </div>
</section>
@endsection
