@extends('layouts.app')
@section('title', 'R&A Business Finance')

@use('App\Services\BusinessFinance\Money')
@php
  $t = $pl['total'];
  $allocTotal = $t['insurance_alloc'] + $t['licence_alloc'];
  $reserveTotal = $reserveSummary->sum('current');
  $vehicleColor = fn ($id) => 'var(--series-' . ($allVehicles->search(fn ($v) => $v->id === $id) + 1) . ')';
  $vehicleHex = ['#257de0', '#f47230', '#00b894'];
  $monthLabels = collect($yearPl['months'])->map(fn ($ym) => \Carbon\Carbon::createFromFormat('!Y-m', $ym)->format('M'))->all();
  $alertStyle = ['critical' => ['danger', 'Overdue'], 'warning' => ['warning', 'Due soon'], 'info' => ['secondary', 'Info']];
@endphp

@section('content')
<div class="bf-page">
  @include('business-finance.partials.header')

  {{-- Filters --}}
  <form method="get" class="bf-card p-3 mb-3 row g-2 align-items-end">
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold" for="bf-year">Year</label>
      <select id="bf-year" name="year" class="form-select form-select-sm">
        @foreach(range(now()->year + 1, now()->year - 4) as $y)
          <option value="{{ $y }}" @selected($period->year === $y)>{{ $y }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold" for="bf-month">Month</label>
      <select id="bf-month" name="month" class="form-select form-select-sm">
        <option value="" @selected(!$period->month)>All Year</option>
        @foreach(range(1, 12) as $m)
          <option value="{{ $m }}" @selected($period->month === $m)>{{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small fw-semibold" for="bf-vehicle">Vehicle</label>
      <select id="bf-vehicle" name="vehicle" class="form-select form-select-sm">
        <option value="">All business vehicles</option>
        @foreach($allVehicles as $v)
          <option value="{{ $v->id }}" @selected($selectedVehicle?->id === $v->id)>{{ $v->plate_no }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small fw-semibold" for="bf-category">Expense category</label>
      <select id="bf-category" name="category" class="form-select form-select-sm">
        <option value="">All categories</option>
        @foreach($categories as $key => $label)
          <option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-12 col-md-2 d-grid">
      <button class="btn btn-dark btn-sm">Apply</button>
    </div>
  </form>

  @if($missingPlates)
    <div class="alert alert-warning">
      These business vehicles were not found in the vehicle list, so they show no figures: <strong>{{ implode(', ', $missingPlates) }}</strong>.
    </div>
  @endif

  @php
    $achieved = $t['target'] > 0 ? min(100, round($t['cash_in'] / $t['target'] * 100)) : 0;
    $hasFinance = $t['finance_paid'] > 0 || $t['finance_interest'] > 0;
    $expensesShown = $category ? $pl['filtered_expense_total'] : $t['cash_out'];
  @endphp

  {{-- Headline: target and what is owed --}}
  <div class="row g-3 mb-3">
    <div class="col-12 col-lg-6">
      <div class="bf-card p-3 h-100">
        <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-2">
          <div>
            <div class="bf-kpi-label">Rent received vs target</div>
            <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($t['cash_in']) }} <span class="bf-of">of {{ Money::whole($t['target']) }}</span></div>
          </div>
          <div class="bf-big-pct">{{ $achieved }}%</div>
        </div>
        <div class="progress mt-2" style="height: 8px" role="progressbar" aria-label="Share of rent target received" aria-valuenow="{{ $achieved }}" aria-valuemin="0" aria-valuemax="100">
          <div class="progress-bar" style="width: {{ $achieved }}%; background: var(--series-1)"></div>
        </div>
        <div class="bf-kpi-note">The target is LKR 60,000 per vehicle per month. It is a goal, not money received.</div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="bf-card p-3 h-100">
        <div class="bf-kpi-label">Rent still owed</div>
        <div class="bf-kpi-value {{ $t['outstanding'] > 0 ? 'bf-neg' : '' }}"><small>LKR</small> {{ Money::whole($t['outstanding']) }}</div>
        <div class="bf-kpi-note">Rent that was due by today but not paid</div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="bf-card p-3 h-100">
        <div class="bf-kpi-label">Money in reserves</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($reserveTotal) }}</div>
        <div class="bf-kpi-note">All 5 reserve funds today</div>
      </div>
    </div>
  </div>

  @include('business-finance.partials.keep-aside')

  {{-- Cash View as a sum --}}
  <div class="bf-card p-3 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <span class="bf-view-tag bf-view-cash">Cash View</span>
      <span class="bf-scope">Real money in and out of the bank, by the date it was paid.</span>
    </div>
    <div class="bf-eq">
      <div class="bf-eq-tile">
        <div class="bf-kpi-label">Rent received</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($t['cash_in']) }}</div>
      </div>
      <div class="bf-eq-op" aria-hidden="true">−</div>
      <div class="bf-eq-tile">
        <div class="bf-kpi-label">All expenses paid{{ $category ? ' (' . $categories[$category] . ' only)' : '' }}</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($expensesShown) }}</div>
        <div class="bf-kpi-note">Repairs, service, insurance &amp; licence</div>
      </div>
      @if($t['finance_paid'] > 0)
        <div class="bf-eq-op" aria-hidden="true">−</div>
        <div class="bf-eq-tile">
          <div class="bf-kpi-label">Finance installments paid</div>
          <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($t['finance_paid']) }}</div>
          <div class="bf-kpi-note">Leasing for new vehicles</div>
        </div>
      @endif
      <div class="bf-eq-op" aria-hidden="true">=</div>
      <div class="bf-eq-tile bf-eq-result">
        <div class="bf-kpi-label">Cash gain / loss</div>
        <div class="bf-kpi-value {{ Money::signClass($t['cash_net']) }}"><small>LKR</small> {{ Money::whole($t['cash_net']) }}</div>
        @if($category)<div class="bf-kpi-note">Uses all categories</div>@endif
      </div>
    </div>
    @if($drawingsTotal !== null)
      <div class="d-flex flex-wrap align-items-center gap-3 mt-2 pt-2 border-top small">
        <span>Owner withdrawals: <strong>LKR {{ Money::whole($drawingsTotal) }}</strong></span>
        <span>Cash kept in the business: <strong class="{{ Money::signClass($t['cash_net'] - $drawingsTotal) }}">LKR {{ Money::whole($t['cash_net'] - $drawingsTotal) }}</strong></span>
        <a href="{{ route('business-finance.drawings.index', ['year' => $period->year]) }}">Owner withdrawals →</a>
        <span class="bf-scope">Personal withdrawals are not business expenses and do not change profit.</span>
      </div>
    @endif
  </div>

  {{-- Management P&L as a sum --}}
  <div class="bf-card p-3 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <span class="bf-view-tag bf-view-mgmt">Management P&amp;L</span>
      <span class="bf-scope">True profit: yearly insurance and licence are shared evenly across 12 months instead of hitting one month.</span>
    </div>
    <div class="bf-eq">
      <div class="bf-eq-tile">
        <div class="bf-kpi-label">Rent earned</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($t['earned']) }}</div>
        <div class="bf-kpi-note">Counted in the month the rent is for</div>
      </div>
      <div class="bf-eq-op" aria-hidden="true">−</div>
      <div class="bf-eq-tile">
        <div class="bf-kpi-label">Repairs &amp; service</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($t['operating']) }}</div>
        <div class="bf-kpi-note">Only when work was done</div>
      </div>
      <div class="bf-eq-op" aria-hidden="true">−</div>
      <div class="bf-eq-tile">
        <div class="bf-kpi-label">Insurance &amp; licence share</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($allocTotal) }}</div>
        <div class="bf-kpi-note">1/12 of the yearly cost each month</div>
      </div>
      @if($t['finance_interest'] > 0)
        <div class="bf-eq-op" aria-hidden="true">−</div>
        <div class="bf-eq-tile">
          <div class="bf-kpi-label">Finance interest</div>
          <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($t['finance_interest']) }}</div>
          <div class="bf-kpi-note">Interest part of installments; the rest repays the loan</div>
        </div>
      @endif
      <div class="bf-eq-op" aria-hidden="true">=</div>
      <div class="bf-eq-tile bf-eq-result">
        <div class="bf-kpi-label">Net profit / loss</div>
        <div class="bf-kpi-value {{ Money::signClass($t['mgmt_net']) }}"><small>LKR</small> {{ Money::whole($t['mgmt_net']) }}</div>
      </div>
    </div>
  </div>

  {{-- Vehicle-wise summary --}}
  <div class="bf-card mb-3">
    <div class="card-header px-3 py-2">Each vehicle · {{ $period->label() }} <span class="bf-scope fw-normal">(click a plate for details)</span></div>
    <div class="table-responsive">
      <table class="table bf-table bf-nowrap mb-0">
        <thead>
          <tr class="bf-group-row">
            <th colspan="2"></th>
            <th colspan="3" class="bf-group bf-group-cash">Cash View</th>
            <th colspan="{{ $hasFinance ? 5 : 4 }}" class="bf-group bf-group-mgmt">Management P&amp;L</th>
          </tr>
          <tr>
            <th>Vehicle</th>
            <th class="bf-num">Target</th>
            <th class="bf-num bf-gs-cash">Received</th>
            <th class="bf-num">Paid out</th>
            <th class="bf-num">Gain / loss</th>
            <th class="bf-num bf-gs-mgmt">Rent earned</th>
            <th class="bf-num">Repairs &amp; service</th>
            <th class="bf-num">Ins. &amp; licence share</th>
            @if($hasFinance)<th class="bf-num">Finance interest</th>@endif
            <th class="bf-num">Profit / loss</th>
          </tr>
        </thead>
        <tbody>
          @foreach($vehicles as $v)
            @php $r = $pl['vehicles'][$v->id]['total']; @endphp
            <tr>
              <td><span class="bf-swatch" style="background: {{ $vehicleColor($v->id) }}"></span><a href="{{ route('business-finance.vehicles.show', ['vehicle' => $v->id, 'year' => $period->year]) }}" class="fw-semibold">{{ $v->plate_no }}</a></td>
              <td class="bf-num text-muted">{{ Money::whole($r['target']) }}</td>
              <td class="bf-num bf-gs-cash">{{ Money::whole($r['cash_in']) }}</td>
              <td class="bf-num">{{ Money::whole($r['cash_out'] + $r['finance_paid']) }}</td>
              <td class="bf-num fw-semibold {{ Money::signClass($r['cash_net']) }}">{{ Money::whole($r['cash_net']) }}</td>
              <td class="bf-num bf-gs-mgmt">{{ Money::whole($r['earned']) }}</td>
              <td class="bf-num">{{ Money::whole($r['operating']) }}</td>
              <td class="bf-num">{{ Money::whole($r['insurance_alloc'] + $r['licence_alloc']) }}</td>
              @if($hasFinance)<td class="bf-num">{{ Money::whole($r['finance_interest']) }}</td>@endif
              <td class="bf-num fw-bold {{ Money::signClass($r['mgmt_net']) }}">{{ Money::whole($r['mgmt_net']) }}</td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr class="fw-bold">
            <td>All business vehicles</td>
            <td class="bf-num text-muted">{{ Money::whole($t['target']) }}</td>
            <td class="bf-num bf-gs-cash">{{ Money::whole($t['cash_in']) }}</td>
            <td class="bf-num">{{ Money::whole($t['cash_out'] + $t['finance_paid']) }}</td>
            <td class="bf-num {{ Money::signClass($t['cash_net']) }}">{{ Money::whole($t['cash_net']) }}</td>
            <td class="bf-num bf-gs-mgmt">{{ Money::whole($t['earned']) }}</td>
            <td class="bf-num">{{ Money::whole($t['operating']) }}</td>
            <td class="bf-num">{{ Money::whole($allocTotal) }}</td>
            @if($hasFinance)<td class="bf-num">{{ Money::whole($t['finance_interest']) }}</td>@endif
            <td class="bf-num {{ Money::signClass($t['mgmt_net']) }}">{{ Money::whole($t['mgmt_net']) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
    <div class="px-3 py-2 bf-scope border-top">
      All amounts in LKR, rounded to the nearest rupee. Insurance and licence payments are in "Paid out" (Cash View) but not in "Repairs &amp; service" (Management P&amp;L), which uses the monthly share instead, so they are never counted twice.
    </div>
  </div>

  {{-- Alerts --}}
  <div class="bf-card mb-3">
    <div class="card-header px-3 py-2">Alerts</div>
    <div class="p-3">
      @forelse($alerts as [$level, $title, $detail])
        <div class="d-flex gap-2 align-items-start mb-2">
          <span class="badge text-bg-{{ $alertStyle[$level][0] }}" style="min-width: 70px">{{ $alertStyle[$level][1] }}</span>
          <div><strong>{{ $title }}</strong><div class="small text-muted">{{ $detail }}</div></div>
        </div>
      @empty
        <div class="text-muted">No alerts.</div>
      @endforelse
    </div>
  </div>

  {{-- Charts (whole selected year) --}}
  <h6 class="mb-2">Trends for {{ $period->year }}{{ $selectedVehicle ? ' · ' . $selectedVehicle->plate_no : '' }}</h6>
  <div class="row g-3 mb-3">
    <div class="col-12 col-xl-6">
      <div class="bf-card h-100">
        <div class="card-header px-3 py-2 d-flex justify-content-between"><span>Monthly income vs expenses</span><span class="bf-view-tag bf-view-cash">Cash View</span></div>
        <div class="p-3"><div class="bf-chart"><canvas id="chIncomeExpense" role="img" aria-label="Rent received and expenses paid each month"></canvas></div></div>
      </div>
    </div>
    <div class="col-12 col-xl-6">
      <div class="bf-card h-100">
        <div class="card-header px-3 py-2 d-flex justify-content-between"><span>Monthly management profit / loss</span><span class="bf-view-tag bf-view-mgmt">Management P&amp;L</span></div>
        <div class="p-3"><div class="bf-chart"><canvas id="chMgmt" role="img" aria-label="Management profit or loss each month"></canvas></div></div>
      </div>
    </div>
    <div class="col-12 col-xl-6">
      <div class="bf-card h-100">
        <div class="card-header px-3 py-2 d-flex justify-content-between"><span>Vehicle profit comparison · {{ $period->year }}</span><span class="bf-view-tag bf-view-mgmt">Management P&amp;L</span></div>
        <div class="p-3"><div class="bf-chart" style="height: 200px"><canvas id="chVehicles" role="img" aria-label="Management profit or loss by vehicle"></canvas></div></div>
      </div>
    </div>
    <div class="col-12 col-xl-6">
      <div class="bf-card h-100">
        <div class="card-header px-3 py-2 d-flex justify-content-between"><span>Expenses by category · {{ $period->year }}</span><span class="bf-view-tag bf-view-cash">Cash View</span></div>
        <div class="p-3">
          @if(empty($yearPl['categories']))
            <div class="text-muted">No expenses recorded.</div>
          @else
            <div class="bf-chart" style="height: {{ max(160, count($yearPl['categories']) * 34 + 40) }}px"><canvas id="chCategories" role="img" aria-label="Expenses paid by category"></canvas></div>
          @endif
        </div>
      </div>
    </div>
    <div class="col-12 col-xl-6">
      <div class="bf-card h-100">
        <div class="card-header px-3 py-2 d-flex justify-content-between"><span>Maintenance cost trend</span><span class="bf-view-tag bf-view-mgmt">Running costs</span></div>
        <div class="p-3"><div class="bf-chart"><canvas id="chMaint" role="img" aria-label="Repairs and service costs each month by vehicle"></canvas></div></div>
      </div>
    </div>
    <div class="col-12 col-xl-6">
      <div class="bf-card h-100">
        <div class="card-header px-3 py-2">Reserve balances &amp; upcoming renewals</div>
        <div class="p-3">
          <table class="table table-sm bf-table mb-3">
            <thead><tr><th>Fund</th><th class="bf-num">Balance today</th></tr></thead>
            <tbody>
              @foreach($reserveSummary as $line)
                <tr>
                  <td>{{ $line['fund']->name }} @if($line['low'])<span class="badge text-bg-warning">Low</span>@endif</td>
                  <td class="bf-num {{ $line['current'] < 0 ? 'bf-neg' : '' }}">{{ Money::lkr($line['current'], false) }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
          <table class="table table-sm bf-table mb-0">
            <thead><tr><th>Next 12 months</th><th>Vehicle</th><th>Due</th><th class="bf-num">Expected</th></tr></thead>
            <tbody>
              @forelse($forecast as $f)
                <tr>
                  <td>{{ $f['type'] }}</td>
                  <td>{{ $f['vehicle']->plate_no }}</td>
                  <td>
                    {{ $f['date_known'] ? $f['due']->format('d M Y') : $f['due']->format('M Y') }}
                    @if($f['due']->isPast() && $f['date_known'])<span class="badge text-bg-danger">Overdue</span>@endif
                  </td>
                  <td class="bf-num">{{ Money::lkr($f['amount'], false) }}</td>
                </tr>
              @empty
                <tr><td colspan="4" class="text-muted">Nothing due.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  {{-- Detail tables for the selected period --}}
  <div class="row g-3">
    <div class="col-12">
      <div class="bf-card">
        <div class="card-header px-3 py-2 d-flex justify-content-between"><span>Rental payments · {{ $period->label() }}</span><span class="bf-view-tag bf-view-info">Monthly rentals</span></div>
        <div class="table-responsive">
          <table class="table table-sm bf-table bf-nowrap mb-0">
            <thead><tr><th>Vehicle</th><th>Rent for</th><th>Due date</th><th class="bf-num">Due</th><th class="bf-num">Received</th><th>Paid on</th><th>Status</th></tr></thead>
            <tbody>
              @forelse($pl['payments'] as $p)
                <tr>
                  <td>{{ $allVehicles->firstWhere('id', $p->vehicle_id)?->plate_no }}</td>
                  <td>
                    {{ \Carbon\Carbon::createFromFormat('!Y-m', $p->month)->format('M Y') }}
                    @if($p->bf_paid_for_earlier_month)
                      <div class="small text-muted">received in {{ $p->paid_date->format('M Y') }}</div>
                    @endif
                  </td>
                  <td>{{ $p->due_date?->format('d M Y') }}</td>
                  <td class="bf-num">{{ Money::lkr($p->amount, false) }}</td>
                  <td class="bf-num">{{ $p->paid_amount !== null ? Money::lkr($p->paid_amount, false) : '—' }}</td>
                  <td>{{ $p->paid_date?->format('d M Y') ?? '—' }}</td>
                  <td>@include('business-finance.partials.payment-status', ['status' => $p->bf_status, 'daysLate' => $p->bf_days_late])</td>
                </tr>
              @empty
                <tr><td colspan="7" class="text-muted">No rental payments in this period.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-12">
      <div class="bf-card">
        <div class="card-header px-3 py-2 d-flex justify-content-between">
          <span>Expenses paid · {{ $period->label() }}{{ $category ? ' · ' . $categories[$category] : '' }}</span>
          <span class="bf-view-tag bf-view-cash">Cash View</span>
        </div>
        <div class="table-responsive">
          <table class="table table-sm bf-table bf-nowrap mb-0">
            <thead><tr><th>Date</th><th>Vehicle</th><th>Category</th><th>Description</th><th class="bf-num">Amount</th></tr></thead>
            <tbody>
              @forelse($pl['expenses'] as $e)
                <tr>
                  <td>{{ $e->service_date->format('d M Y') }}</td>
                  <td>{{ $allVehicles->firstWhere('id', $e->vehicle_id)?->plate_no }}</td>
                  <td>{{ $categories[$e->bf_category] ?? $e->bf_category }}</td>
                  <td class="bf-wrap">{{ $e->part_name }}</td>
                  <td class="bf-num">{{ Money::lkr($e->amount, false) }}</td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-muted">No expenses recorded in this period. Repairs and service only appear when entered.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        <div class="px-3 py-2 bf-scope border-top">From Vehicle Maintenance records. Categories are worked out from the description.</div>
      </div>
    </div>
  </div>
</div>

@php
  $chart = [
      'months' => $monthLabels,
      'cashIn' => collect($yearPl['monthly'])->pluck('cash_in')->map(fn ($v) => round($v, 2))->values(),
      'cashOut' => collect($yearPl['monthly'])->pluck('cash_out')->map(fn ($v) => round($v, 2))->values(),
      'mgmt' => collect($yearPl['monthly'])->pluck('mgmt_net')->map(fn ($v) => round($v, 2))->values(),
      'vehicles' => $vehicles->map(fn ($v) => [
          'label' => $v->plate_no,
          'color' => $vehicleHex[$allVehicles->search(fn ($a) => $a->id === $v->id)] ?? '#257de0',
          'net' => round($yearPl['vehicles'][$v->id]['total']['mgmt_net'] ?? 0, 2),
          'maint' => collect($yearPl['vehicles'][$v->id]['months'] ?? [])->pluck('operating')->map(fn ($x) => round($x, 2))->values(),
      ])->values(),
      'categories' => collect($yearPl['categories'])->map(fn ($v, $k) => ['label' => $categories[$k] ?? $k, 'value' => round($v, 2)])->values(),
  ];
@endphp
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(() => {
  const d = @json($chart);
  const fmt = (v) => (v < 0 ? '−' : '') + 'LKR ' + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const axisK = (v) => (v < 0 ? '−' : '') + (Math.abs(v) >= 1000 ? (Math.abs(v) / 1000).toLocaleString('en-US') + 'k' : Math.abs(v));
  Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
  Chart.defaults.color = '#64748b';
  const grid = { color: '#e2e8f0' };
  const tooltip = { callbacks: { label: (c) => `${c.dataset.label || c.label}: ${fmt(c.parsed.y ?? c.parsed.x)}` } };
  const bar = { borderRadius: 4, borderSkipped: 'start', maxBarThickness: 28 };

  new Chart(document.getElementById('chIncomeExpense'), {
    type: 'bar',
    data: { labels: d.months, datasets: [
      { label: 'Rent received', data: d.cashIn, backgroundColor: '#257de0', ...bar },
      { label: 'Expenses paid', data: d.cashOut, backgroundColor: '#f47230', ...bar },
    ] },
    options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
      plugins: { tooltip, legend: { position: 'top', align: 'end', labels: { boxWidth: 10, boxHeight: 10 } } },
      scales: { x: { grid: { display: false } }, y: { grid, ticks: { callback: axisK } } } },
  });

  new Chart(document.getElementById('chMgmt'), {
    type: 'bar',
    data: { labels: d.months, datasets: [{ label: 'Management P&L', data: d.mgmt,
      backgroundColor: d.mgmt.map(v => v < 0 ? '#ec4647' : '#257de0'), ...bar }] },
    options: { maintainAspectRatio: false, plugins: { tooltip, legend: { display: false } },
      scales: { x: { grid: { display: false } }, y: { grid, ticks: { callback: axisK } } } },
  });

  new Chart(document.getElementById('chVehicles'), {
    type: 'bar',
    data: { labels: d.vehicles.map(v => v.label), datasets: [{ label: 'Management P&L', data: d.vehicles.map(v => v.net),
      backgroundColor: d.vehicles.map(v => v.color), ...bar }] },
    options: { indexAxis: 'y', maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => fmt(c.parsed.x) } } },
      scales: { x: { grid, ticks: { callback: axisK } }, y: { grid: { display: false } } } },
  });

  const cat = document.getElementById('chCategories');
  if (cat) new Chart(cat, {
    type: 'bar',
    data: { labels: d.categories.map(c => c.label), datasets: [{ label: 'Paid', data: d.categories.map(c => c.value), backgroundColor: '#257de0', ...bar }] },
    options: { indexAxis: 'y', maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => fmt(c.parsed.x) } } },
      scales: { x: { grid, ticks: { callback: axisK } }, y: { grid: { display: false } } } },
  });

  new Chart(document.getElementById('chMaint'), {
    type: 'line',
    data: { labels: d.months, datasets: d.vehicles.map(v => ({ label: v.label, data: v.maint, borderColor: v.color, backgroundColor: v.color,
      borderWidth: 2, pointRadius: 3, pointHoverRadius: 5, tension: 0 })) },
    options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
      plugins: { tooltip, legend: { display: d.vehicles.length > 1, position: 'top', align: 'end', labels: { boxWidth: 10, boxHeight: 10 } } },
      scales: { x: { grid: { display: false } }, y: { grid, beginAtZero: true, ticks: { callback: axisK } } } },
  });
})();
</script>
@endsection
