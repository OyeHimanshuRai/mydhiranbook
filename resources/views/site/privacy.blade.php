@extends('site.layout')
@section('title', 'Privacy Policy')

@section('content')
<!-- DRAFT: owner must review before go-live -->
<section class="lp-legal-head">
    <div class="lp-in">
        <h1>Privacy Policy</h1>
        <p class="lp-lead"><x-site.biz key="legal_name"/> runs MyDhiranBook. This page explains what we collect, why, and the rights you have under the Digital Personal Data Protection Act, 2023 and the Information Technology Act, 2000.</p>
        <div class="lp-legal-meta">
            <a href="/terms">Terms of Service</a>
            <a href="/contact">Contact</a>
            <span>Last updated: 11 December 2026</span>
        </div>
    </div>
</section>

<section class="lp-in lp-legal-body">
    <h2>1. What we collect</h2>
    <ul>
        <li>Account details: your name, email address, mobile number and password (stored hashed).</li>
        <li>Business details you enter: shop name, address and staff accounts.</li>
        <li>Records you enter into MyDhiranBook: borrowers, their KYC details and documents, pledged items, loans and payments. You, the shop, decide what to enter.</li>
        <li>Aadhaar: we keep only the last 4 digits of a borrower's Aadhaar number (shown as XXXX-XXXX-1234). The full number is never stored.</li>
        <li>Access details: your access term and the start and end dates of your access term. We take no payment details.</li>
        <li>Basic technical data such as IP address and session cookies, used to keep you signed in and keep the service secure. If you use the phone app and allow notifications, we also keep your phone's push notification token.</li>
    </ul>
    <p>MyDhiranBook is for businesses. It is not meant for anyone under 18.</p>

    <h2>2. Why we use it</h2>
    <p>To provide and secure the service, send you account emails and notifications, and answer your requests. We do not sell your data and do not use borrower records for advertising.</p>

    <h2>3. Borrower data: who is responsible</h2>
    <p>Borrower and KYC information belongs to the shop that entered it. Under the Digital Personal Data Protection Act, 2023 the shop is the Data Fiduciary for its borrowers, and <x-site.biz key="legal_name"/> is the shop's Data Processor: we process borrower data only on the shop's instructions, only to run MyDhiranBook. Each shop's records are kept separate and are visible only to that shop's users. Borrowers who want to see, correct or erase their data should ask their shop first; we help the shop answer.</p>

    <h2>4. Who we share it with</h2>
    <p>Only the service providers we need to run MyDhiranBook, and authorities where the law requires it:</p>
    <ul>
        <li>Hostinger: our servers, located in Mumbai, India. All records are stored there.</li>
        <li>Google (Gmail): sends account and verification emails.</li>
        <li>Expo and Google Firebase Cloud Messaging: deliver phone app notifications. They receive the push token and the notification text only.</li>
    </ul>

    <h2>5. Storage and security</h2>
    <p>Data is stored on secured servers with access controls, hashed passwords and encrypted connections. PAN and the masked Aadhaar number are also encrypted in the database. No system is perfectly secure, so please keep your password safe.</p>

    <h2>6. Retention</h2>
    <p>We keep a shop's records while its access term is active. If the access term ends and is not extended, we delete the shop's records 12 months after the end date, unless a law requires us to keep them longer. Backup copies are overwritten in the normal backup cycle. You can ask us to export or delete your data at any time.</p>

    <h2>7. Your rights</h2>
    <p>You can ask to see a summary of your data, correct or update it, erase it, or withdraw your consent. Withdrawing consent ends our processing, so we can no longer run your account. You can also nominate another person to use these rights for you if you die or become unable to. To use any of these rights, email us from your registered email address. If you are not satisfied with our answer, you can complain to the Data Protection Board of India.</p>

    <h2>8. Deleting your account</h2>
    <ol>
        <li>Email <x-site.biz key="email"/> from the email address registered on your account, with the subject "Delete my account".</li>
        <li>We confirm the request by email within 48 hours.</li>
        <li>Within 30 days we delete your account, your shop's records and your staff logins, and sign out every phone. We keep only what a law requires us to keep, and only for as long as it requires.</li>
    </ol>
    <p>The same steps apply to accounts used in the MyDhiranBook phone app.</p>

    <h2>9. Data breaches</h2>
    <p>If a personal data breach affects your records, we will tell you and the Data Protection Board of India without delay, as the law requires, along with what happened and what you can do.</p>

    <h2>10. Grievance Officer</h2>
    <p>Grievance Officer, <x-site.biz key="legal_name"/>, <x-site.biz key="address"/>. Email <x-site.biz key="email"/>. We acknowledge every complaint within 48 hours and resolve it within one month.</p>

    <h2>11. Contact</h2>
    <p><x-site.biz key="legal_name"/>, <x-site.biz key="address"/>. Email <x-site.biz key="email"/>.</p>
</section>
@endsection
