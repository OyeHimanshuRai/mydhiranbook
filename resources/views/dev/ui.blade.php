{{-- /dev/ui: every component, size, variant and state on one page. Local only (routes/web.php). The size audit (tests/js/ui-size-audit.mjs) measures this page
     at 360 / 768 / 1280: every control carries data-ui="<tier>" (sm|md|lg) and the audit asserts its height against that tier. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>UI components</title>
    @isset($staticCss)@foreach($staticCss as $href)<link rel="stylesheet" href="{{ $href }}">@endforeach @else @vite(['resources/css/app.css', 'resources/css/dhiran.css', 'resources/js/app.js']) @endisset
</head>
<body class="dh-app">
<main style="max-width: 1100px; margin: 0 auto; padding: var(--fl-gutter);">
<div class="kc-stack">

<x-ui.page-header title="UI components" subtitle="One scale for every control: sm 32 (desktop), md 44 phone / 40 desktop, lg 48.">
    <x-ui.button variant="primary" data-ui="md">Primary action</x-ui.button>
    <x-slot:more><a href="#buttons">Buttons</a><a href="#fields">Fields</a></x-slot:more>
</x-ui.page-header>

<x-ui.card title="Buttons" id="buttons">
    <div class="kc-stack">
        @foreach(['sm', 'md', 'lg'] as $size)
            <div class="kc-btn-group">
                @foreach(['primary', 'secondary', 'danger', 'ghost'] as $variant)
                    <x-ui.button :variant="$variant" :size="$size" data-ui="{{ $size }}">{{ ucfirst($variant) }} {{ $size }}</x-ui.button>
                @endforeach
                <x-ui.button :size="$size" icon="download" data-ui="{{ $size }}">With icon</x-ui.button>
                <x-ui.button :size="$size" loading data-ui="{{ $size }}">Loading</x-ui.button>
                <x-ui.button :size="$size" id="ui-disabled-{{ $size }}" disabled reason="Fill the amount first" data-ui="{{ $size }}">Disabled</x-ui.button>
                <x-ui.icon-button icon="x" label="Close" :size="$size" bordered data-ui="{{ $size }}" />
            </div>
        @endforeach
        <p class="kc-hint">sm is 44 tall on phone and tablet (a finger needs it) and 32 on desktop; its hit area is 44 either way.</p>
    </div>
</x-ui.card>

<x-ui.card title="Search beside buttons: same height" id="search">
    <form class="kc-toolbar" onsubmit="return false">
        <x-ui.search placeholder="Search loans" data-ui="md" />
        <x-ui.button data-ui="md" icon="list-filter">Filters</x-ui.button>
        <x-ui.button variant="primary" data-ui="md">Search</x-ui.button>
    </form>
</x-ui.card>

<x-ui.card title="Fields" id="fields">
    <div class="kc-fields">
        <x-ui.field label="Customer name" name="name" required hint="As on the Aadhaar card"><x-ui.input name="name" data-ui="md" /></x-ui.field>
        <x-ui.field label="Phone" name="phone" error="Enter a 10 digit number"><x-ui.input name="phone" type="tel" value="98" invalid data-ui="md" /></x-ui.field>
        <x-ui.field label="Scheme" name="scheme"><x-ui.select name="scheme" data-ui="md"><option>Monthly interest</option><option>Daily interest</option></x-ui.select></x-ui.field>
        <x-ui.field label="Disabled" name="dis"><x-ui.input name="dis" value="Locked" disabled data-ui="md" /></x-ui.field>
        <x-ui.field label="Large (auth, onboarding)" name="big"><x-ui.input name="big" size="lg" data-ui="lg" /></x-ui.field>
        <x-ui.field class="kc-span-all" label="Notes" name="notes"><x-ui.textarea name="notes" /></x-ui.field>
    </div>
</x-ui.card>

<x-ui.card title="Chips, tabs, badges">
    <div class="kc-stack">
        <div class="kc-chips"><x-ui.chip :pressed="true" data-ui="chip">Active</x-ui.chip><x-ui.chip :pressed="false" data-ui="chip">Closed</x-ui.chip><x-ui.chip href="#" data-ui="chip">Overdue</x-ui.chip></div>
        <x-ui.tabs :items="[['label' => 'Loans', 'href' => '#', 'on' => true], ['label' => 'Customers', 'href' => '#'], ['label' => 'Notices', 'href' => '#']]" />
        <div class="kc-cluster"><x-ui.badge tone="ok">Active</x-ui.badge><x-ui.badge tone="warn">Due soon</x-ui.badge><x-ui.badge tone="err">Overdue</x-ui.badge><x-ui.badge tone="info">Renewed</x-ui.badge><x-ui.badge>Closed</x-ui.badge></div>
    </div>
</x-ui.card>

<x-ui.card title="Feedback">
    <div class="kc-stack">
        <x-ui.banner tone="warn" title="Subscription ends in 3 days">Renew to keep adding loans.<x-slot:action><x-ui.button size="sm" data-ui="sm">Renew</x-ui.button></x-slot:action></x-ui.banner>
        <x-ui.banner tone="err" title="Offline">You are offline. Changes will not be saved.</x-ui.banner>
        <x-ui.banner tone="ok">Backup finished.</x-ui.banner>
        <div class="kc-stack" style="--kc-gap: var(--sp-2)">
            <x-ui.toast tone="ok">Payment of Rs 5,000 recorded for loan #123.</x-ui.toast>
            <x-ui.toast tone="err">Could not save. Check your internet and try again.</x-ui.toast>
        </div>
        <x-ui.empty title="No loans match “rah”" text="Try another name or clear the filters."><x-ui.button variant="primary" data-ui="md">Clear filters</x-ui.button></x-ui.empty>
        <div class="kc-stack" style="--kc-gap: var(--sp-2)"><x-ui.skeleton control /><x-ui.skeleton width="60%" /></div>
    </div>
</x-ui.card>

<x-ui.table :columns="[['label' => 'Loan'], ['label' => 'Customer'], ['label' => 'Phone', 'priority' => 'low'], ['label' => 'Outstanding', 'num' => true], ['label' => 'Status']]" caption="Sample loans">
    @foreach([['DH-18', 'Rahul Verma', '9876543210', '48,250', 'ok', 'Active'], ['DH-17', 'Sunita Devi', '9812345678', '12,000', 'err', 'Overdue']] as $r)
        <tr>
            <td data-label="Loan">{{ $r[0] }}</td><td data-label="Customer">{{ $r[1] }}</td><td data-label="Phone" data-priority="low">{{ $r[2] }}</td>
            <td data-label="Outstanding" class="kc-num">{{ $r[3] }}</td><td data-label="Status"><x-ui.badge :tone="$r[4]">{{ $r[5] }}</x-ui.badge></td>
        </tr>
    @endforeach
</x-ui.table>

<x-ui.card title="Table: phone cards, tablet drops low columns, desktop real table" id="table-demo">
    <p class="kc-hint">Resize to 360, 768 and 1280. The second table has more rows than its 14rem height: the body scrolls under the sticky header and the scrollbar starts below the header row.</p>
</x-ui.card>
<x-ui.table max-height="14rem" :columns="[['label' => 'Loan'], ['label' => 'Customer'], ['label' => 'Phone', 'priority' => 'low'], ['label' => 'Outstanding', 'num' => true], ['label' => 'Status']]" caption="Scrolling sample loans">
    @foreach(range(1, 12) as $i)
        <tr>
            <td data-label="Loan">DH-{{ 30 - $i }}</td><td data-label="Customer">Customer {{ $i }}</td><td data-label="Phone" data-priority="low">98765432{{ str_pad($i, 2, '0', STR_PAD_LEFT) }}</td>
            <td data-label="Outstanding" class="kc-num">{{ number_format(4000 * $i + 250) }}</td><td data-label="Status"><x-ui.badge tone="ok">Active</x-ui.badge></td>
        </tr>
    @endforeach
</x-ui.table>

<x-ui.card title="Skeletons (the placeholders a slow page shows)" id="skeletons">
    <p class="kc-hint">Each variant at phone, tablet and desktop width. In the app they appear only when a page takes longer than 200 ms (150 ms for live search) and then stay at least 300 ms.</p>
    @foreach(['table' => 3, 'cards' => 3, 'form' => 2, 'detail' => 2] as $v => $n)
        <h3 class="kc-label" style="margin-top:var(--sp-4)">{{ $v }}</h3>
        <div style="display:flex;gap:var(--sp-4);flex-wrap:wrap;align-items:flex-start">
            @foreach(['360px', '768px', '100%'] as $w)
                <div style="flex:0 1 {{ $w }};min-width:0;max-width:100%;padding:var(--sp-3);background:var(--kh-paper);border-radius:var(--kh-radius-card)"><x-dhiran.skeleton :variant="$v" :rows="$n" :page="$v === 'table'" /></div>
            @endforeach
        </div>
    @endforeach
</x-ui.card>
<x-ui.card title="Overlays">
    <div class="kc-btn-group">
        <x-ui.button data-ui="md" onclick="document.getElementById('demoSheet').showModal()">Open sheet</x-ui.button>
        <x-ui.button variant="danger" data-ui="md" onclick="document.getElementById('demoConfirm').showModal()">Cancel loan…</x-ui.button>
    </div>
</x-ui.card>
<x-ui.card title="List filter dropdown" id="filter-select">
    <form method="GET" action="#" class="dh-fbar-row" style="display:flex;gap:var(--sp-2);flex-wrap:wrap">
        <div class="kc-search" style="flex:1 1 14rem"><x-icon name="search" size="20" /><input type="search" name="search" placeholder="Search" aria-label="Search"></div>
        <x-ui.filter-select name="show" label="Loan state" selected="active" :options="[['', 'All', 26], ['active', 'Active loan', 19], ['paid', 'Fully paid', 2], ['none', 'No loan yet', 5]]" />
    </form>
</x-ui.card>
<x-ui.card title="Checkbox, radio, file, tabs, toggle" id="more-controls">
    <div class="kc-stack">
        <x-ui.check name="demo_a" value="1">I have checked the amounts</x-ui.check>
        <x-ui.check type="radio" name="demo_r" value="a">Cash</x-ui.check>
        <x-ui.file-input name="demo_file" accept=".pdf,.jpg" aria-label="Choose a file" style="max-width:26rem" />
        <x-ui.tablist label="Demo tabs"><x-ui.tab selected>Staff</x-ui.tab><x-ui.tab>Roles</x-ui.tab></x-ui.tablist>
        <x-ui.toggle-group label="Demo toggle"><button type="button" aria-pressed="true">Day</button><button type="button" aria-pressed="false">Month</button></x-ui.toggle-group>
        <div class="kc-btn-group"><x-ui.button variant="dark">Dark</x-ui.button><x-ui.button variant="success">Success</x-ui.button></div>
    </div>
</x-ui.card>
<x-ui.card title="Focus" id="focus">
    <p class="kc-muted">Click or tab into each: a navy 1px border and a soft glow, no outline. The red one is invalid. Buttons keep their ring for keyboard only.</p>
    <div class="kc-btn-group">
        <div class="kc-search" style="max-width:16rem"><x-icon name="search" size="20" /><input type="search" placeholder="Search" aria-label="Search focus demo"></div>
        <x-ui.input name="focus_demo" placeholder="Text field" style="max-width:14rem" />
        <x-ui.input name="focus_bad" placeholder="Invalid field" :invalid="true" style="max-width:14rem" />
        <x-ui.select name="focus_sel" style="max-width:10rem"><option>Choose</option><option>One</option></x-ui.select>
        <x-ui.button>Button</x-ui.button>
    </div>
</x-ui.card>
<x-ui.card title="Scrollbars" id="scrollbars">
    <p class="kc-muted">One slim rounded bar everywhere; it darkens and thickens under the pointer. Phones keep their own.</p>
    <div class="dh-table-wrap" tabindex="0" role="region" aria-label="Wide scrolling table" style="max-height:9rem;overflow:auto;border:1px solid var(--kh-rule);border-radius:var(--kh-radius)">
        <table style="min-width:60rem;width:100%"><tbody>@for($i = 1; $i <= 12; $i++)<tr><td>DH-{{ $i }}</td><td>Asha Verma</td><td>Gold chain 22K</td><td>₹ {{ number_format($i * 12500) }}</td><td>Active</td><td>Matures in {{ $i * 3 }} days</td></tr>@endfor</tbody></table>
    </div>
</x-ui.card>
<x-ui.sheet id="demoSheet" title="Repay loan"><x-ui.field label="Amount" name="amt"><x-ui.input name="amt" inputmode="numeric" /></x-ui.field><x-slot:footer><x-ui.button onclick="this.closest('dialog').close()">Cancel</x-ui.button><x-ui.button variant="primary">Submit payment</x-ui.button></x-slot:footer></x-ui.sheet>
<x-ui.confirm id="demoConfirm" title="Cancel this loan?" action="#" confirm="Cancel loan" :level="3"><p>The loan DH-18 will be marked cancelled. This cannot be undone.</p></x-ui.confirm>

</div>
</main>
</body>
</html>
