<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
{{-- Shared header, sub-navigation and styles for R&A Business Finance pages. --}}
<style>
  .bf-page {
    --bf-border: #dbe4ef;
    --bf-muted: #64748b;
    --bf-text: #0f172a;
    --bf-head-bg: #f8fbff;
    --bf-pos: #047857;
    --bf-neg: #b91c1c;
    --series-1: #257de0;
    --series-2: #f47230;
    --series-3: #00b894;
    --loss: #ec4647;
  }
  .bf-page h4, .bf-page h5, .bf-page h6 { font-weight: 700; color: var(--bf-text); }
  .bf-card { background: #fff; border: 1px solid var(--bf-border); border-radius: .9rem; box-shadow: 0 5px 14px rgba(15,23,42,.04); }
  .bf-card .card-header { background: var(--bf-head-bg); border-bottom: 1px solid var(--bf-border); font-weight: 700; border-radius: .9rem .9rem 0 0; }
  .bf-kpi-label { color: var(--bf-muted); font-weight: 600; font-size: .85rem; margin-bottom: .3rem; }
  .bf-kpi-value { color: var(--bf-text); font-weight: 800; font-size: 1.45rem; line-height: 1.1; font-variant-numeric: tabular-nums; }
  .bf-kpi-note { color: var(--bf-muted); font-size: .78rem; margin-top: .3rem; }
  .bf-view-tag { display: inline-block; font-size: .7rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; padding: .15rem .5rem; border-radius: 999px; }
  .bf-view-cash { background: #e0f2fe; color: #075985; }
  .bf-view-mgmt { background: #ede9fe; color: #5b21b6; }
  .bf-view-info { background: #f1f5f9; color: #334155; }
  .bf-pos { color: var(--bf-pos); }
  .bf-neg { color: var(--bf-neg); }
  .bf-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  .bf-table th { background: var(--bf-head-bg); color: var(--bf-muted); font-size: .8rem; font-weight: 700; white-space: nowrap; }
  .bf-table td, .bf-table th { vertical-align: middle; }
  .bf-subnav { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: 1rem; }
  .bf-subnav a { border: 1px solid var(--bf-border); border-radius: 999px; padding: .35rem .85rem; font-size: .85rem; font-weight: 600; color: #334155; text-decoration: none; background: #fff; }
  .bf-subnav a.active { background: #0f172a; color: #fff; border-color: #0f172a; }
  .bf-chart { position: relative; height: 280px; }
  .bf-swatch { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: .35rem; vertical-align: baseline; }
  .bf-scope { font-size: .85rem; color: var(--bf-muted); }
  .bf-hold { border-left: 4px solid #f2a600; }
  .bf-hold-big { background: #fffbeb; border: 1px solid #fde68a; border-radius: .7rem; padding: .75rem .9rem; }
  .bf-emergency { background: #fef2f2; border: 1px solid #fecaca; border-radius: .7rem; padding: .75rem .9rem; }
  .bf-kpi-value { white-space: nowrap; }
  .bf-kpi-value small { font-size: .55em; font-weight: 700; color: var(--bf-muted); letter-spacing: .03em; }
  .bf-of { font-size: .55em; font-weight: 600; color: var(--bf-muted); }
  .bf-big-pct { font-size: 1.9rem; font-weight: 800; color: var(--bf-text); }
  .bf-eq { display: flex; flex-wrap: wrap; align-items: stretch; gap: .5rem; }
  .bf-eq-tile { flex: 1 1 190px; border: 1px solid var(--bf-border); border-radius: .7rem; padding: .75rem .9rem; background: #fbfdff; }
  .bf-eq-result { background: #f1f5f9; border-color: #cbd5e1; }
  .bf-eq-op { align-self: center; font-size: 1.6rem; font-weight: 700; color: #94a3b8; padding: 0 .1rem; }
  .bf-nowrap td, .bf-nowrap th { white-space: nowrap; }
  .bf-nowrap td.bf-wrap { white-space: normal; min-width: 260px; }
  .bf-group-row th { background: #fff; border-bottom: 0; padding-bottom: 0; }
  .bf-group { text-align: center; font-size: .72rem !important; letter-spacing: .05em; text-transform: uppercase; border-radius: .4rem .4rem 0 0; }
  .bf-group-cash { background: #e0f2fe !important; color: #075985 !important; }
  .bf-group-mgmt { background: #ede9fe !important; color: #5b21b6 !important; }
  .bf-gs-cash, .bf-gs-mgmt { border-left: 2px solid var(--bf-border); }
  @media (max-width: 767.98px) { .bf-eq-op { display: none; } .bf-eq-tile { flex-basis: 100%; } }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
  <div>
    <h4 class="mb-1">R&amp;A Business Finance</h4>
    <div class="bf-scope">
      Business vehicles only:
      @foreach($allVehicles as $v){{ $v->plate_no }}@if(!$loop->last) · @endif @endforeach.
      Personal vehicles are excluded from every figure.
    </div>
  </div>
  @isset($period)
    <div class="text-end">
      <div class="fw-bold">{{ $period->label() }}</div>
      <div class="bf-scope">{{ $period->start()->format('d M Y') }} – {{ $period->end()->format('d M Y') }}</div>
    </div>
  @endisset
</div>

<nav class="bf-subnav" aria-label="Business Finance sections">
  <a href="{{ route('business-finance.dashboard') }}" class="{{ request()->routeIs('business-finance.dashboard') ? 'active' : '' }}">Overview</a>
  @foreach($allVehicles as $v)
    <a href="{{ route('business-finance.vehicles.show', $v->id) }}" class="{{ request()->routeIs('business-finance.vehicles.show') && (int) request()->route('vehicle') === $v->id ? 'active' : '' }}">{{ $v->plate_no }}</a>
  @endforeach
  <a href="{{ route('business-finance.renewals.index') }}" class="{{ request()->routeIs('business-finance.renewals.*') ? 'active' : '' }}">Insurance &amp; Licence</a>
  <a href="{{ route('business-finance.reserves.index') }}" class="{{ request()->routeIs('business-finance.reserves.*') ? 'active' : '' }}">Savings Funds</a>
  <a href="{{ route('business-finance.growth.index') }}" class="{{ request()->routeIs('business-finance.growth.*') ? 'active' : '' }}">Grow the Business</a>
  <a href="{{ route('business-finance.drawings.index') }}" class="{{ request()->routeIs('business-finance.drawings.*') ? 'active' : '' }}">Personal Money</a>
</nav>

@php $bfFresh = \App\Services\BusinessFinance\FreshStart::date(); @endphp
@if($bfFresh && isset($period))
  @if(\App\Services\BusinessFinance\FreshStart::isHistory($period))
    <div class="alert alert-secondary py-2 small"><i class="bi bi-clock-history"></i> <strong>History.</strong> This period is before the fresh start on {{ $bfFresh->format('d M Y') }}. It is kept for your records and is not part of the new business figures.</div>
  @elseif($period->start()->lessThan($bfFresh))
    <div class="alert alert-primary py-2 small">Counting from the <strong>fresh start on {{ $bfFresh->format('d M Y') }}</strong>. Earlier records in this period are history and are not included.</div>
  @endif
@endif

@if($errors->any())
  <div class="alert alert-danger">
    <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
  </div>
@endif
