@extends('site.layout')
@section('title', 'Pledge-loan software for jewellers')
@section('bodyclass', 'site-home')
@section('description', 'Your gold and silver pledge book, beautifully in order. Manage borrowers, loans, interest, repayments and printed receipts with MyDhiranBook.')

@push('styles')
@vite('resources/css/landing.css')
@endpush
@push('styles')
<noscript><style>.hl-laptop-fallback { opacity: 1 !important; animation: none !important; }</style></noscript>
@endpush

@section('content')
<section class="hl-hero" data-laptop-hero aria-labelledby="hl-title">
    <div class="hl-hero-sticky">
        <div class="hl-hero-copy" data-hero-copy>
            <h1 id="hl-title">Your pledge business.<br><span>Beautifully in order.</span></h1>
            <p class="hl-lead">Gold and silver pledges. Interest and repayments. Every borrower, every receipt.<br class="hl-desktop-break"> One clear loan book, at your counter or on the go.</p>
            <div class="hl-actions">
                <a class="lp-btn lp-btn--primary" href="/register">Get started <x-icon name="arrow-right" size="18" /></a>
                <a class="lp-btn lp-btn--outline" href="/pricing">See pricing</a>
            </div>
        </div>
        <figure class="hl-laptop-stage" aria-label="A laptop opening to show MyDhiranBook">
            <div class="hl-laptop" data-laptop-model="/models/landing/tevy-laptop.glb" data-laptop-screen="/images/landing/dhiran-active-loan.jpg">
                <img class="hl-laptop-fallback" src="/images/landing/dhiran-active-laptop.jpg" alt="A silver laptop showing an active MyDhiranBook loan, a fictional borrower's profile photo and outstanding balance. Synthetic demonstration data." width="785" height="540" fetchpriority="high">
                <canvas class="hl-laptop-canvas" aria-hidden="true"></canvas>
            </div>
        </figure>
    </div>
    <span id="laptop-open" class="hl-open-anchor" aria-hidden="true"></span>
</section>

<section class="hl-section hl-intro" aria-labelledby="hl-intro-title">
    <div class="hl-in">
        <div class="hl-section-heading">
            <h2 id="hl-intro-title">The book is full.<br>Your day doesn’t have to be.</h2>
            <p>Less looking through registers. More knowing exactly where things stand.</p>
        </div>
        <div class="hl-principles">
            <article><x-icon name="users" size="28" /><h3>Know the borrower.</h3><p>Profiles, Aadhaar card details, PAN and private photos stay with the person, ready for the next visit.</p></article>
            <article><x-icon name="calculator" size="28" /><h3>See the whole balance.</h3><p>Principal, interest and repayments belong in one loan history. Find what’s due without piecing it together.</p></article>
            <article><x-icon name="printer" size="28" /><h3>Hand over a clear receipt.</h3><p>Print the pledge or payment record at the counter. Choose the details and photos your customers see.</p></article>
        </div>
    </div>
</section>
<section class="lp-band lp-band--surface hl-workflow" id="workflow" aria-labelledby="lp-specimen-heading">
    <div class="lp-in lp-specimen-grid">
        <div class="lp-specimen-intro">
            <h2 id="lp-specimen-heading">From the first pledge<br>to the final receipt</h2>
            <p class="lp-section-lead">
                The details stay together. The numbers stay clear. Follow a sample pledge through entry, repayment and printing.
            </p>
            <div class="lp-tabs lp-tabs--stacked" role="tablist" aria-label="Sample counter views">
                <button type="button" class="lp-tab" role="tab" id="lp-tab-pledge" aria-selected="true" aria-controls="lp-panel-pledge" data-lp-tab="pledge">Pledge entry</button>
                <button type="button" class="lp-tab" role="tab" id="lp-tab-repay" aria-selected="false" aria-controls="lp-panel-repay" tabindex="-1" data-lp-tab="repay">Repayment</button>
                <button type="button" class="lp-tab" role="tab" id="lp-tab-receipt" aria-selected="false" aria-controls="lp-panel-receipt" tabindex="-1" data-lp-tab="receipt">Receipt preview</button>
            </div>
        </div>

        <div class="lp-frame">
            <div class="lp-panel" role="tabpanel" id="lp-panel-pledge" aria-labelledby="lp-tab-pledge" data-lp-panel="pledge">
                <div class="lp-panel-head">
                    <div>
                        <h3>Loan LN-1048</h3>
                        <p class="lp-panel-sub">Sample pledge calculation</p>
                    </div>
                    <span class="lp-status lp-status--ok">Active</span>
                </div>
                <dl class="lp-kv">
                    <div><dt>Borrower</dt><dd>Ramesh Soni</dd></div>
                    <div><dt>Pledged item</dt><dd>Gold chain (22K, 916)</dd></div>
                    <div><dt>Gross and stone weight</dt><dd>19.200 g less 0.800 g</dd></div>
                    <div><dt>Net and fine metal</dt><dd>18.400 g net, 16.854 g fine</dd></div>
                    <div><dt>Principal lent</dt><dd class="lp-fig">&#8377;52,000.00</dd></div>
                    <div><dt>Interest rate</dt><dd>1.50% per month (6 months)</dd></div>
                </dl>
                <div class="lp-panel-foot">
                    <span>Maximum loan at 75% LTV</span>
                    <strong>&#8377;1,05,337.50 limit available</strong>
                </div>
            </div>

            <div class="lp-panel" role="tabpanel" id="lp-panel-repay" aria-labelledby="lp-tab-repay" data-lp-panel="repay" hidden>
                <div class="lp-panel-head">
                    <div>
                        <h3>Repayment LN-1048</h3>
                        <p class="lp-panel-sub">Sample part-payment entry</p>
                    </div>
                    <span class="lp-status lp-status--accent">Part paid</span>
                </div>
                <dl class="lp-kv">
                    <div><dt>Opening principal</dt><dd>&#8377;52,000.00</dd></div>
                    <div><dt>Interest collected (2 months)</dt><dd>&#8377;1,560.00</dd></div>
                    <div><dt>Principal reduced</dt><dd>&#8377;10,000.00</dd></div>
                    <div><dt>Total paid at counter</dt><dd class="lp-fig">&#8377;11,560.00</dd></div>
                    <div><dt>Remaining principal</dt><dd class="lp-fig">&#8377;42,000.00</dd></div>
                    <div><dt>Next monthly interest</dt><dd>&#8377;630.00 per month</dd></div>
                </dl>
                <div class="lp-panel-foot">
                    <span>Balance status</span>
                    <strong>Recalculated on &#8377;42,000.00</strong>
                </div>
            </div>

            <div class="lp-panel" role="tabpanel" id="lp-panel-receipt" aria-labelledby="lp-tab-receipt" data-lp-panel="receipt" hidden>
                <div class="lp-panel-head">
                    <div>
                        <h3>Pledge receipt</h3>
                        <p class="lp-panel-sub">Sample A5 counter printout</p>
                    </div>
                    <span class="lp-status">Copy</span>
                </div>
                <dl class="lp-kv">
                    <div><dt>Issue date</dt><dd>25 Nov 2026</dd></div>
                    <div><dt>Borrower</dt><dd>Ramesh Soni</dd></div>
                    <div><dt>Ornament detail</dt><dd>Gold chain (22K, HUID)</dd></div>
                    <div><dt>Verified weight</dt><dd>18.400 g net metal</dd></div>
                    <div><dt>Loan principal</dt><dd class="lp-fig">&#8377;52,000.00</dd></div>
                    <div><dt>Monthly terms</dt><dd>1.50% flat monthly</dd></div>
                </dl>
                <div class="lp-panel-foot">
                    <span>Printed field rules</span>
                    <strong>Configured in shop settings</strong>
                </div>
            </div>
        </div>
    </div>
</section>


<section class="hl-section hl-counter" aria-labelledby="hl-counter-title">
    <div class="hl-in hl-split">
        <figure class="hl-photo"><img src="/images/landing/weighing-kyc.jpg" alt="Gold and silver ornaments beside a counter weighing scale and phone" width="1200" height="896" loading="lazy"></figure>
        <div>
            <h2 id="hl-counter-title">Made for the way<br>your counter works.</h2>
            <p class="hl-section-lead">From weighing the ornament to settling the loan, the next step stays close at hand.</p>
            <div class="hl-feature-list">
                <article><h3>Weigh. Value. Lend.</h3><p>Gross weight, stone deductions and purity turn into net metal weight and a loan-to-value ceiling.</p></article>
                <article><h3>Collect with the full picture.</h3><p>Record interest, part-payments and full repayments. Renew, close or forfeit a loan with its history intact.</p></article>
                <article><h3>Keep the evidence with the entry.</h3><p>Borrower photos, ID proofs and pledged-item images stay private to your shop.</p></article>
            </div>
        </div>
    </div>
</section>

<section class="hl-section hl-control" aria-labelledby="hl-control-title">
    <div class="hl-in">
        <div class="hl-control-heading"><h2 id="hl-control-title">Your shop.<br>Your book. Your rules.</h2><p>Stay in control, even when you’re away from the counter.</p></div>
        <div class="hl-control-grid">
            <article><x-icon name="lock-keyhole" size="28" /><h3>Reports for the owner.</h3><p>Active loans, overdue accounts, interest, cashbook and profitability reports sit behind a password and permissions.</p></article>
            <article><x-icon name="users" size="28" /><h3>The right access for each person.</h3><p>Give staff their own accounts, with access to the borrower, loan and payment tasks their role needs.</p></article>
            <article><x-icon name="book-open" size="28" /><h3>Bring your existing book along.</h3><p>Import running loans from a spreadsheet or enter opening balances from your paper register.</p></article>
            <article><x-icon name="smartphone" size="28" /><h3>At your counter. In your pocket.</h3><p>Use a desktop or tablet in the shop, and check your book from your phone when you’re out.</p></article>
        </div>
    </div>
</section>

<section class="hl-section hl-faq" aria-labelledby="hl-faq-title">
    <div class="hl-in hl-faq-layout">
        <div><h2 id="hl-faq-title">A few things<br>you might ask.</h2><p>Still have a question?<br><a href="/contact">Talk to us <x-icon name="arrow-right" size="16" /></a></p></div>
        <div class="hl-questions">
            <details><summary>How do I get started?<x-icon name="plus" size="20" /></summary><p>Register your account, verify your email and send your shop details. Once we approve your shop, your one-year access starts, with staff logins included.</p></details>
            <details><summary>Can I bring my existing loans?<x-icon name="plus" size="20" /></summary><p>Yes. Enter old loans with their opening balances, or use the Old Loans spreadsheet template to review and import your running pledges.</p></details>
            <details><summary>Can I use it on my phone?<x-icon name="plus" size="20" /></summary><p>Yes. MyDhiranBook works in your browser on phones, tablets and computers. You need an internet connection to use your shop’s book.</p></details>
            <details><summary>Can I choose what prints on receipts?<x-icon name="plus" size="20" /></summary><p>Yes. Receipt settings let you choose which fields print, add your terms, and include a customer profile photo and pledged-item photos on the pledge receipt. The loan number always prints.</p></details>
            <details><summary>What can my staff see?<x-icon name="plus" size="20" /></summary><p>You assign permissions to your staff roles. Financial reports have their own access checks and password confirmation, while each staff member uses a separate login.</p></details>
        </div>
    </div>
</section>

<section class="hl-close" aria-labelledby="hl-close-title">
    <div class="hl-in">
        <h2 id="hl-close-title">A new chapter<br>for your pledge book.</h2>
        <p>Keep the business you know. Open a clearer way to run it.</p>
        <a class="lp-btn" href="/register">Register your shop <x-icon name="arrow-right" size="18" /></a>
        <p class="hl-close-note">Verify your email. Send your shop details. We’ll take it from there.</p>
        <div class="hl-colophon" aria-hidden="true">mydhiranbook<span>.</span></div>
    </div>
</section>
@endsection

@push('scripts')
@vite('resources/js/landing.js')
@endpush
