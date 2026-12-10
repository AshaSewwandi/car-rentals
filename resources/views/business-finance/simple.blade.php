@extends('layouts.app')
@section('title', 'R&A Business Finance')

@use('App\Services\BusinessFinance\Money')
@php
  $t = $pl['total'];
  $spent = $t['cash_out'] + $t['finance_paid'];
  $left = $t['cash_net'];

  // Month switcher
  $base = $period->month ? \Carbon\Carbon::create($period->year, $period->month, 1) : null;
  $prev = $base ? $base->copy()->subMonth() : null;
  $next = $base ? $base->copy()->addMonth() : null;

  // Keep aside (same rules as the full view)
  $soonEnd = now()->addMonths(3)->endOfMonth();
  $soon = $upcoming->filter(fn ($i) => $i['overdue'] || $i['due']->lessThanOrEqualTo($soonEnd))->values();
  $holdNow = $soon->sum('to_hold') + $emergency['short'];
  // Overdue items are held in full now, so only upcoming ones are spread per month.
  $perMonth = $upcoming->where('overdue', false)->sum('per_month') + $emergency['per_month'];
  $ePct = $emergency['target'] > 0 ? min(100, max(0, $emergency['balance']) / $emergency['target'] * 100) : 100;

  $carColors = ['#257de0', '#f47230', '#00b894', '#6a4ce2', '#ec4647'];
  $todoIcon = ['critical' => ['bi-exclamation-octagon-fill', '#dc2626'], 'warning' => ['bi-exclamation-triangle-fill', '#d97706'], 'info' => ['bi-info-circle-fill', '#64748b']];
  $typeIcon = ['insurance' => 'bi-shield-check', 'licence' => 'bi-card-text', 'finance' => 'bi-bank', 'service' => 'bi-wrench-adjustable'];

  $chart = [
      'labels' => collect($yearPl['months'])->map(fn ($ym) => \Carbon\Carbon::createFromFormat('!Y-m', $ym)->format('M'))->values(),
      'in' => collect($yearPl['monthly'])->map(fn ($c) => round($c['cash_in']))->values(),
      'out' => collect($yearPl['monthly'])->map(fn ($c) => round($c['cash_out'] + $c['finance_paid']))->values(),
  ];
@endphp

@section('content')
@include('business-finance.partials.simple-styles')

<div class="sf">
  {{-- Hero --}}
  <section class="sf-hero">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
      <div>
        <h1>R&amp;A Business Finance</h1>
        <div class="sub">{{ $allVehicles->pluck('plate_no')->implode(' · ') }} · personal vehicles not included</div>
      </div>
      <div class="sf-switch" aria-label="Choose period">
        @if($prev)
          <a href="{{ route('business-finance.dashboard', ['year' => $prev->year, 'month' => $prev->month]) }}" aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
          <span class="now">{{ $base->format('F Y') }}</span>
          <a href="{{ route('business-finance.dashboard', ['year' => $next->year, 'month' => $next->month]) }}" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
          <a href="{{ route('business-finance.dashboard', ['year' => $period->year, 'month' => '']) }}">Whole year</a>
        @else
          <a href="{{ route('business-finance.dashboard', ['year' => $period->year - 1, 'month' => '']) }}" aria-label="Previous year"><i class="bi bi-chevron-left"></i></a>
          <span class="now">{{ $period->year }}</span>
          <a href="{{ route('business-finance.dashboard', ['year' => $period->year + 1, 'month' => '']) }}" aria-label="Next year"><i class="bi bi-chevron-right"></i></a>
          <a href="{{ route('business-finance.dashboard') }}">This month</a>
        @endif
      </div>
    </div>

    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-arrow-down-circle"></i> Rent received</div>
          <div class="val"><small>LKR</small>{{ Money::whole($t['cash_in']) }}</div>
          @if($t['late_cash_in'] > 0)
            <div class="small mt-1" style="opacity:.85">incl. LKR {{ Money::whole($t['late_cash_in']) }} late rent for earlier months</div>
          @endif
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-arrow-up-circle"></i> Spent on the cars</div>
          <div class="val"><small>LKR</small>{{ Money::whole($spent) }}</div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="sf-stat result">
          <div class="lbl"><i class="bi bi-wallet2"></i> Money left</div>
          <div class="val {{ $left >= 0 ? 'sf-good' : 'sf-bad' }}"><small>LKR</small>{{ Money::whole($left) }}</div>
        </div>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-3">
      @if($pl['history'])
        <span class="sf-chip" style="background:#fff;color:#334155"><i class="bi bi-clock-history"></i> History · before the fresh start</span>
      @elseif($pl['fresh_start'] && $period->start()->lessThan($pl['fresh_start']))
        <span class="sf-chip"><i class="bi bi-flag"></i> Counting from {{ $pl['fresh_start']->format('d M Y') }}</span>
      @endif
      <span class="sf-chip" title="Rent for the period minus repairs, minus 1/12 of yearly insurance and licence for each month">
        <i class="bi bi-graph-up-arrow"></i> Real profit: <b>LKR {{ Money::whole($t['mgmt_net']) }}</b>
      </span>
      @if($t['outstanding'] > 0)
        <span class="sf-chip"><i class="bi bi-hourglass-split"></i> Rent still owed: <b>LKR {{ Money::whole($t['outstanding']) }}</b></span>
      @endif
      @if(($drawingsTotal ?? 0) > 0)
        <span class="sf-chip"><i class="bi bi-person"></i> Taken for personal use: <b>LKR {{ Money::whole($drawingsTotal) }}</b></span>
      @endif
    </div>
  </section>

  {{-- Fresh start / business cash --}}
  @php $isSuper = auth()->user()->isSuperAdmin(); @endphp
  @if($businessCash)
    @php $bc = $businessCash; @endphp
    <div class="sf-card mb-3" style="height: auto">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <h2 class="mb-2"><span class="sf-icon" style="background:#dcfce7;color:#047857"><i class="bi bi-cash-stack"></i></span> Business cash since the fresh start</h2>
        <span class="sf-muted">Started {{ $bc['start']->format('d M Y') }} with LKR {{ Money::whole($bc['opening']) }}
          @if($isSuper)· <a href="#" data-bs-toggle="collapse" data-bs-target="#fresh-form">change</a>@endif
        </span>
      </div>
      <div class="row g-3 align-items-center">
        <div class="col-12 col-md-4">
          <div class="sf-big {{ $bc['cash'] >= 0 ? 'sf-good' : 'sf-bad' }}"><small>LKR</small>{{ Money::whole($bc['cash']) }}</div>
          <div class="sf-muted">The business should have this much now</div>
        </div>
        <div class="col-12 col-md-8">
          <div class="d-flex flex-wrap gap-2 align-items-center small">
            <span class="sf-pill" style="background:#f1f5f9;color:#334155">Started {{ Money::whole($bc['opening']) }}</span>
            <span>+</span><span class="sf-pill" style="background:#e0f2fe;color:#075985">Rent {{ Money::whole($bc['cash_in']) }}</span>
            <span>−</span><span class="sf-pill" style="background:#ffedd5;color:#9a3412">Spent {{ Money::whole($bc['cash_out']) }}</span>
            <span>−</span><span class="sf-pill" style="background:#f3e8ff;color:#6b21a8">Personal {{ Money::whole($bc['drawings']) }}</span>
          </div>
          <div class="d-flex flex-wrap gap-4 mt-3">
            <div><div class="sf-muted">In reserve funds</div><div class="fw-bold">LKR {{ Money::whole($bc['reserves']) }}</div></div>
            <div><div class="sf-muted">Free to use</div><div class="fw-bold {{ $bc['free'] >= 0 ? '' : 'sf-bad' }}">LKR {{ Money::whole($bc['free']) }}</div></div>
            <div><div class="sf-muted">Real profit so far</div><div class="fw-bold {{ $bc['profit'] >= 0 ? 'sf-good' : 'sf-bad' }}">LKR {{ Money::whole($bc['profit']) }}</div></div>
          </div>
        </div>
      </div>
      @if($bc['cash'] < 0)
        <div class="alert alert-warning py-2 small mt-3 mb-0">The business has paid out more than it has received since the fresh start. Record the rent you have received on the Payments page; if it is all recorded, rent must come in before anything can be saved.</div>
      @elseif($bc['free'] < 0)
        <div class="alert alert-warning py-2 small mt-3 mb-0">More is set aside in the savings funds than the business has in cash. Check the savings fund entries, or record the rent you have received.</div>
      @endif
    </div>
  @elseif($isSuper)
    <div class="sf-card mb-3" style="height: auto; border: 2px dashed #93c5fd; background: #f8fbff">
      <h2><span class="sf-icon" style="background:#dbeafe;color:#1d4ed8"><i class="bi bi-flag"></i></span> Start fresh</h2>
      <p class="sf-muted mb-2">Treat a date as the business's new beginning. From then on, only new rent and expenses are counted, starting from the cash you have on that day. Old records stay as history and are never changed.</p>
      <button class="btn btn-primary btn-sm rounded-pill px-3" type="button" data-bs-toggle="collapse" data-bs-target="#fresh-form">Set the fresh start</button>
    </div>
  @endif

  @if($isSuper)
    <div class="collapse mb-3 {{ $errors->has('start_date') || $errors->has('opening_cash') ? 'show' : '' }}" id="fresh-form">
      <div class="sf-card" style="height: auto">
        <form method="post" action="{{ route('business-finance.fresh-start.update') }}" class="row g-2 align-items-end">
          @csrf @method('PUT')
          <div class="col-6 col-md-3">
            <label class="form-label small fw-semibold" for="fs-date">Fresh start date</label>
            <input id="fs-date" type="date" name="start_date" max="{{ now()->toDateString() }}" class="form-control form-control-sm" value="{{ old('start_date', ($businessCash['start'] ?? now())->toDateString()) }}" required>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-semibold" for="fs-cash">Business cash on that day (LKR)</label>
            <input id="fs-cash" type="number" step="0.01" min="0" name="opening_cash" class="form-control form-control-sm" value="{{ old('opening_cash', $businessCash['opening'] ?? 0) }}" required>
          </div>
          <div class="col-12 col-md-6 d-flex gap-2">
            <button class="btn btn-primary btn-sm">Save</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="this.form.reset()" data-bs-toggle="collapse" data-bs-target="#fresh-form">Cancel</button>
          </div>
          @error('start_date')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
          @error('opening_cash')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
        </form>
        @if($businessCash)
          <form method="post" action="{{ route('business-finance.fresh-start.destroy') }}" class="mt-2" onsubmit="return confirm('Remove the fresh start? All old records will be counted again.')">
            @csrf @method('DELETE')
            <button class="btn btn-link btn-sm text-danger px-0">Remove the fresh start</button>
          </form>
        @endif
      </div>
    </div>
  @endif

  <nav class="sf-links mb-3" aria-label="Business Finance sections">
    <a href="{{ route('business-finance.renewals.index') }}"><i class="bi bi-shield-check"></i> Insurance &amp; Licence</a>
    <a href="{{ route('business-finance.reserves.index') }}"><i class="bi bi-safe"></i> Reserves</a>
    <a href="{{ route('business-finance.growth.index') }}"><i class="bi bi-plus-circle"></i> New vehicles &amp; analysis</a>
    <a href="{{ route('business-finance.drawings.index') }}"><i class="bi bi-person"></i> Personal withdrawals</a>
    <a href="{{ route('vehicle-maintenance.index') }}"><i class="bi bi-wrench"></i> Add a repair</a>
    <a href="{{ route('payments.index') }}"><i class="bi bi-cash-coin"></i> Add rent payment</a>
  </nav>

  <div class="row g-3">
    {{-- Keep aside --}}
    <div class="col-12 col-lg-6">
      <div class="sf-card">
        <h2><span class="sf-icon" style="background:#fef3c7;color:#b45309"><i class="bi bi-piggy-bank"></i></span> Keep this money aside</h2>
        <div class="d-flex flex-wrap align-items-end gap-3 mb-1">
          <div class="sf-big {{ $holdNow > 0 ? 'sf-bad' : 'sf-good' }}"><small>LKR</small>{{ Money::whole($holdNow) }}</div>
          <div class="sf-muted mb-2">for the next 3 months · save <b>LKR {{ Money::whole($perMonth) }}</b> a month</div>
        </div>

        <div class="mt-3 mb-3">
          <div class="d-flex justify-content-between small mb-1">
            <span><i class="bi bi-life-preserver"></i> Emergency fund for breakdowns</span>
            <span>{{ Money::whole(max(0, $emergency['balance'])) }} / {{ Money::whole($emergency['target']) }}</span>
          </div>
          <div class="sf-bar"><div style="width: {{ $ePct }}%; background: {{ $ePct >= 100 ? '#059669' : '#dc2626' }}"></div></div>
        </div>

        <ul class="sf-list">
          @forelse($soon->take(4) as $i)
            <li>
              <i class="bi {{ $typeIcon[$i['type']] ?? 'bi-dot' }} fs-5 {{ $i['overdue'] ? 'sf-bad' : 'text-secondary' }}"></i>
              <div>
                <div class="fw-semibold">{{ ucfirst($i['type'] === 'finance' ? 'lease installment' : $i['type']) }} · {{ $i['vehicle'] }}</div>
                <div class="sf-muted">{{ $i['overdue'] ? 'Overdue since ' : 'Due ' }}{{ $i['date_known'] ? $i['due']->format('d M Y') : $i['due']->format('M Y') }}</div>
              </div>
              <span class="amt">{{ $i['to_hold'] > 0 ? Money::whole($i['to_hold']) : 'Covered' }}</span>
            </li>
          @empty
            <li class="sf-muted">No insurance, licence or lease payments in the next 3 months.</li>
          @endforelse
        </ul>
      </div>
    </div>

    {{-- To do --}}
    <div class="col-12 col-lg-6">
      <div class="sf-card">
        <h2><span class="sf-icon" style="background:#fee2e2;color:#b91c1c"><i class="bi bi-list-check"></i></span> Things to do</h2>
        <ul class="sf-list">
          @forelse(array_slice($alerts, 0, 6) as [$level, $title, $detail])
            <li>
              <i class="bi {{ $todoIcon[$level][0] }} fs-5" style="color: {{ $todoIcon[$level][1] }}"></i>
              <div>
                <div class="fw-semibold">{{ $title }}</div>
                <div class="sf-muted">{{ $detail }}</div>
              </div>
            </li>
          @empty
            <li><i class="bi bi-check-circle-fill fs-5 sf-good"></i><div class="fw-semibold">All good — nothing needs attention.</div></li>
          @endforelse
        </ul>
        @if(count($alerts) > 6)
          <div class="sf-muted mt-2">+ {{ count($alerts) - 6 }} more in <a href="{{ request()->fullUrlWithQuery(['view' => 'full']) }}">full details</a></div>
        @endif
      </div>
    </div>
  </div>

  {{-- Cars --}}
  <div class="sf-section">Your cars · {{ $period->label() }}</div>
  <div class="row g-3">
    @foreach($vehicles as $idx => $v)
      @php
        $r = $pl['vehicles'][$v->id]['total'];
        $carLeft = $r['cash_net'];
        $collected = $r['target'] > 0 ? min(100, round($r['earned'] / $r['target'] * 100)) : null;
        $color = $carColors[$allVehicles->search(fn ($a) => $a->id === $v->id) % count($carColors)];
      @endphp
      <div class="col-12 col-md-6 col-xl-4">
        <a href="{{ route('business-finance.vehicles.show', ['vehicle' => $v->id, 'year' => $period->year]) }}" class="text-reset">
          <div class="sf-card sf-car" style="--car: {{ $color }}">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <div>
                <div class="plate"><i class="bi bi-car-front-fill" style="color: {{ $color }}"></i> {{ $v->plate_no }}</div>
                <div class="sf-muted">{{ trim($v->make . ' ' . $v->model) }}</div>
              </div>
              @if($carLeft > 0)
                <span class="sf-pill sf-good"><i class="bi bi-arrow-up-right"></i> Earning</span>
              @elseif($carLeft < 0)
                <span class="sf-pill sf-bad"><i class="bi bi-arrow-down-right"></i> Losing</span>
              @else
                <span class="sf-pill" style="background:#f1f5f9;color:#475569">No activity</span>
              @endif
            </div>
            <div class="row-stat"><span class="sf-muted">Rent received</span><b>LKR {{ Money::whole($r['cash_in']) }}</b></div>
            @if($r['late_cash_in'] > 0)
              <div class="small sf-muted text-end" style="margin-top:-4px">incl. LKR {{ Money::whole($r['late_cash_in']) }} late rent for earlier months</div>
            @endif
            <div class="row-stat"><span class="sf-muted">Spent</span><b>LKR {{ Money::whole($r['cash_out'] + $r['finance_paid']) }}</b></div>
            <div class="row-stat border-top pt-2 mt-1"><span class="fw-semibold">Money left</span><b class="{{ $carLeft >= 0 ? 'sf-good' : 'sf-bad' }}">LKR {{ Money::whole($carLeft) }}</b></div>
            @if($collected !== null)
              <div class="d-flex justify-content-between small mt-2 mb-1"><span class="sf-muted">Rent collected vs target</span><span>{{ $collected }}%</span></div>
              <div class="sf-bar"><div style="width: {{ $collected }}%; background: {{ $color }}"></div></div>
            @endif
            <div class="small mt-3" style="color: {{ $color }}">See details <i class="bi bi-arrow-right"></i></div>
          </div>
        </a>
      </div>
    @endforeach
  </div>

  {{-- One chart --}}
  <div class="sf-section">Money in and out · {{ $period->year }}</div>
  <div class="sf-card mb-3" style="height: auto">
    <div style="position: relative; height: 260px"><canvas id="sfChart" role="img" aria-label="Rent received and money spent each month"></canvas></div>
  </div>

  <div class="text-center my-4">
    <a class="btn btn-outline-primary rounded-pill px-4" href="{{ request()->fullUrlWithQuery(['view' => 'full']) }}">
      <i class="bi bi-table"></i> Show full details
    </a>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(() => {
  const d = @json($chart);
  const fmt = (v) => 'LKR ' + Math.round(v).toLocaleString('en-US');
  new Chart(document.getElementById('sfChart'), {
    type: 'bar',
    data: { labels: d.labels, datasets: [
      { label: 'Rent received', data: d.in, backgroundColor: '#257de0', borderRadius: 6, maxBarThickness: 26 },
      { label: 'Spent', data: d.out, backgroundColor: '#f47230', borderRadius: 6, maxBarThickness: 26 },
    ] },
    options: {
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { position: 'top', align: 'end', labels: { boxWidth: 12, boxHeight: 12, usePointStyle: true } },
        tooltip: { callbacks: { label: (c) => `${c.dataset.label}: ${fmt(c.parsed.y)}` } },
      },
      scales: {
        x: { grid: { display: false } },
        y: { grid: { color: '#eef2f7' }, ticks: { callback: (v) => (v >= 1000 ? v / 1000 + 'k' : v) } },
      },
    },
  });
})();
</script>
@endsection
