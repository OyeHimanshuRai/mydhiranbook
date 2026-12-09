<x-dhiran-layout title="Reports">
    <x-dhiran.page-header>
        <div>
            <h1 class="page-title">Reports</h1>
            <p class="page-subtitle">Pledge loan analytics and reports</p>
        </div>
        <div class="page-actions">
            <x-dhiran.btn-collapse icon="arrow-left" label="Back to Loans" :href="route('dhiran.loans')" />
        </div>
    </x-dhiran.page-header>

    <div class="content-inner dhiran-reports-root">

        {{-- Date Range Filter --}}
        <div class="dh-filter-card">
            <form method="GET" action="{{ route('dhiran.reports.index') }}" class="dh-filter-row">
                <div class="dh-filter-field">
                    <label for="rep-from" class="dh-label-upper block mb-2">From Date</label>
                    <input type="date" id="rep-from" name="from" value="{{ request('from', now()->startOfMonth()->toDateString()) }}"
                           class="dh-form-control">
                </div>
                <div class="dh-filter-field">
                    <label for="rep-to" class="dh-label-upper block mb-2">To Date</label>
                    <input type="date" id="rep-to" name="to" value="{{ request('to', now()->toDateString()) }}"
                           class="dh-form-control">
                </div>
                <div class="dh-filter-field">
                    <label for="rep-type" class="dh-label-upper block mb-2">Report Type</label>
                    <select id="rep-type" name="type" class="dh-form-control dh-native-select">
                        <option value="active" {{ request('type', 'active') === 'active' ? 'selected' : '' }}>Active Loans</option>
                        <option value="overdue" {{ request('type') === 'overdue' ? 'selected' : '' }}>Overdue Loans</option>
                        <option value="interest" {{ request('type') === 'interest' ? 'selected' : '' }}>Interest Collection</option>
                        <option value="forfeiture" {{ request('type') === 'forfeiture' ? 'selected' : '' }}>Forfeiture</option>
                        <option value="cashbook" {{ request('type') === 'cashbook' ? 'selected' : '' }}>Cashbook</option>
                        <option value="profitability" {{ request('type') === 'profitability' ? 'selected' : '' }}>Profitability</option>
                    </select>
                </div>
                <div class="dh-filter-actions">
                    <button type="submit" class="btn btn-dark btn-sm">Generate Report</button>
                </div>
            </form>
        </div>

        {{-- Report cards: each goes to its own report page and keeps the date range chosen above. --}}
        @php $range = array_filter(request()->only(['from', 'to'])); @endphp
        <div class="dr-report-grid">
            <a href="{{ route('dhiran.reports.active', $range) }}" class="dr-report-card">
                <div class="dr-report-icon"><x-icon name="badge-check" /></div>
                <div class="dr-report-title">Active Loans Report</div>
                <div class="dr-report-desc">All currently active pledge loans with principal, outstanding, and maturity details.</div>
            </a>
            <a href="{{ route('dhiran.reports.overdue', $range) }}" class="dr-report-card">
                <div class="dr-report-icon"><x-icon name="clock" /></div>
                <div class="dr-report-title">Overdue Loans Report</div>
                <div class="dr-report-desc">Loans past maturity date, with days overdue.</div>
            </a>
            <a href="{{ route('dhiran.reports.interest', $range) }}" class="dr-report-card">
                <div class="dr-report-icon"><x-icon name="calculator" /></div>
                <div class="dr-report-title">Interest Collection Report</div>
                <div class="dr-report-desc">Interest received within the selected date range, broken down by loan.</div>
            </a>
            <a href="{{ route('dhiran.reports.forfeiture', $range) }}" class="dr-report-card">
                <div class="dr-report-icon"><x-icon name="triangle-alert" /></div>
                <div class="dr-report-title">Forfeiture Report</div>
                <div class="dr-report-desc">Forfeited loans with the amount written off.</div>
            </a>
            <a href="{{ route('dhiran.reports.cashbook', $range) }}" class="dr-report-card">
                <div class="dr-report-icon"><x-icon name="book-open" /></div>
                <div class="dr-report-title">Cashbook Report</div>
                <div class="dr-report-desc">All loan disbursements and collections within the period.</div>
            </a>
            <a href="{{ route('dhiran.reports.profitability', $range) }}" class="dr-report-card">
                <div class="dr-report-icon"><x-icon name="trending-up" /></div>
                <div class="dr-report-title">Profitability Report</div>
                <div class="dr-report-desc">Interest income, processing fees, and net profit from pledge loan operations.</div>
            </a>
        </div>
    </div>
</x-dhiran-layout>
