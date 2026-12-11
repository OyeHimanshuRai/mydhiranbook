@extends('site.layout')
@section('title', 'Terms of Service')

@section('content')
<!-- DRAFT: owner must review before go-live -->
<section class="lp-legal-head">
    <div class="lp-in">
        <h1>Terms of Service</h1>
        <p class="lp-lead">These terms are between <x-site.biz key="legal_name"/> ("we", "us") and the business or person who creates a MyDhiranBook account ("you").</p>
        <div class="lp-legal-meta">
            <a href="/privacy">Privacy Policy</a>
            <a href="/contact">Contact</a>
            <span>Last updated: 11 December 2026</span>
        </div>
    </div>
</section>

<section class="lp-in lp-legal-body">
    <h2>1. The service</h2>
    <p>MyDhiranBook is online software for recording and managing pledge loans, borrowers, repayments and reports. You are responsible for the loans you make and for following the laws that apply to your lending business, including holding any licence your State's money-lenders or pawnbrokers law requires. MyDhiranBook does not lend money.</p>

    <h2>2. Access term</h2>
    <p>You register, verify your email and send us your shop details. Your business space is created after we approve the shop. Access is granted for 1 year after approval, see the <a href="/pricing">pricing page</a>. It does not renew by itself; we extend it when the year ends. There is nothing to pay on this site.</p>

    <h2>3. After the access term ends</h2>
    <p>When the year ends, access to your shop is blocked until we extend it. Contact us to extend. If access is not extended, we delete your shop's records 12 months after the access term ends, as described in the <a href="/privacy">Privacy Policy</a>.</p>

    <h2>4. Your account</h2>
    <p>Keep your password secret and make sure the staff you add follow these terms. You are responsible for activity under your account.</p>

    <h2>5. Acceptable use</h2>
    <p>Do not use MyDhiranBook for anything unlawful, to harm others, to attack or overload the service, to access another shop's data, or to resell the service without our written permission.</p>

    <h2>6. Your data</h2>
    <p>Your shop owns the borrower, loan and other records you enter. You grant us the right to store and process them only to run the service for you. How we handle them is described in the <a href="/privacy">Privacy Policy</a>. You are responsible for having the right to enter your borrowers' information.</p>
    <p>For your borrowers' personal data, you are the Data Fiduciary under the Digital Personal Data Protection Act, 2023, and we are your Data Processor. We process that data only on your instructions and only to run MyDhiranBook, keep it confidential, use only the service providers listed in the Privacy Policy, help you answer your borrowers' requests, and tell you without delay about a personal data breach that affects your records. You must collect your borrowers' data lawfully and tell them how it is used. MyDhiranBook keeps only the last 4 digits of an Aadhaar number.</p>

    <h2>7. Cancellation</h2>
    <p>You can stop using MyDhiranBook at any time. Ask us to delete or export your data and we will do so. We take no payment on this site, so there is nothing to refund here.</p>

    <h2>8. Availability</h2>
    <p>We work to keep MyDhiranBook available but do not promise it will be uninterrupted or error free. Keep your own copies of records you cannot afford to lose.</p>

    <h2>9. Limit of liability</h2>
    <p>To the extent the law allows, our total liability to you for any claim is limited to the amount you paid us, if any, in the 12 months before the claim arose, and we are not liable for indirect or consequential loss, including lost profit or lost business.</p>

    <h2>10. Termination</h2>
    <p>You may stop using MyDhiranBook at any time. We may suspend or end an account that breaks these terms, after notice where reasonably possible.</p>

    <h2>11. Changes</h2>
    <p>We may update these terms. Continued use after an update means you accept it.</p>

    <h2>12. Governing law</h2>
    <p>These terms are governed by the laws of <x-site.biz key="jurisdiction"/>, and the courts at Ahmedabad, Gujarat have exclusive jurisdiction.</p>

    <h2>13. Contact</h2>
    <p><x-site.biz key="legal_name"/>, <x-site.biz key="address"/>. Email <x-site.biz key="email"/>. For complaints, see the Grievance Officer in the <a href="/privacy">Privacy Policy</a>.</p>
</section>
@endsection
