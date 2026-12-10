@extends('layouts.app')
@section('title', 'Business Finance · ' . $vehicle->plate_no)

@use('App\Services\BusinessFinance\Money')
@php
  $s = $vehicle->bf_settings;
  $spent = $r['cash_out'] + $r['finance_paid'];
  $left = $r['cash_net'];
  $route = fn (array $q) => route('business-finance.vehicles.show', ['vehicle' => $vehicle->id] + $q);

  $base = $period->month ? \Carbon\Carbon::create($period->year, $period->month, 1) : null;
  $prev = $base?->copy()->subMonth();
  $next = $base?->copy()->addMonth();

  $collected = $r['target'] > 0 ? (int) round(min(100, $r['earned'] / $r['target'] * 100)) : null;
  $payPill = [
      'paid' => ['#dcfce7', '#047857', 'Paid'],
      'partial' => ['#e0f2fe', '#075985', 'Part paid'],
      'overdue' => ['#fee2e2', '#b91c1c', 'Not paid'],
      'pending' => ['#f1f5f9', '#475569', 'Not due yet'],
  ];
  $catIcon = ['repairs' => 'bi-wrench', 'service' => 'bi-droplet', 'tyres' => 'bi-circle', 'battery' => 'bi-battery-half', 'mechanical' => 'bi-gear', 'other' => 'bi-three-dots', 'insurance' => 'bi-shield-check', 'licence' => 'bi-card-text'];
  $today = now()->startOfDay();
@endphp

@section('content')
@include('business-finance.partials.simple-styles')

<div class="bf-page sf">
  @include('business-finance.partials.header')

  <section class="sf-hero">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
      <div>
        <h1><i class="bi bi-car-front"></i> {{ $vehicle->plate_no }} <span style="font-weight:500;opacity:.75">{{ trim($vehicle->make . ' ' . $vehicle->model) }}</span></h1>
        <div class="sub">Rent target LKR {{ Money::whole($s['monthly_rent_target']) }} a month</div>
      </div>
      <div class="sf-switch" aria-label="Choose period">
        @if($base)
          <a href="{{ $route(['year' => $prev->year, 'month' => $prev->month]) }}" aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
          <span class="now">{{ $base->format('F Y') }}</span>
          <a href="{{ $route(['year' => $next->year, 'month' => $next->month]) }}" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
          <a href="{{ $route(['year' => $period->year, 'month' => '']) }}">Whole year</a>
        @else
          <a href="{{ $route(['year' => $period->year - 1, 'month' => '']) }}" aria-label="Previous year"><i class="bi bi-chevron-left"></i></a>
          <span class="now">{{ $period->year }}</span>
          <a href="{{ $route(['year' => $period->year + 1, 'month' => '']) }}" aria-label="Next year"><i class="bi bi-chevron-right"></i></a>
          <a href="{{ $route([]) }}">This month</a>
        @endif
      </div>
    </div>

    <div class="row g-2 align-items-stretch">
      <div class="col-12 col-md-4">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-arrow-down-circle"></i> Rent received</div>
          <div class="val"><small>LKR</small>{{ Money::whole($r['cash_in']) }}</div>
          @if($r['late_cash_in'] > 0)
            <div class="small" style="opacity:.85">incl. LKR {{ Money::whole($r['late_cash_in']) }} late rent for earlier months</div>
          @endif
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-arrow-up-circle"></i> Spent on this car</div>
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
        <i class="bi bi-graph-up-arrow"></i> Real profit: <b>LKR {{ Money::whole($r['mgmt_net']) }}</b>
      </span>
      @if($r['outstanding'] > 0)
        <span class="sf-chip"><i class="bi bi-hourglass-split"></i> Rent still owed: <b>LKR {{ Money::whole($r['outstanding']) }}</b></span>
      @endif
      @if($collected !== null)
        <span class="sf-chip"><i class="bi bi-bullseye"></i> Rent collected: <b>{{ $collected }}%</b> of target</span>
      @endif
    </div>
  </section>

  <div class="sf-links mb-3">
    <a href="{{ route('payments.index') }}"><i class="bi bi-cash-coin"></i> Add rent payment</a>
    <a href="{{ route('vehicle-maintenance.index') }}"><i class="bi bi-wrench-adjustable"></i> Add a repair or cost</a>
    <a href="{{ route('business-finance.renewals.index') }}"><i class="bi bi-shield-check"></i> Insurance &amp; licence</a>
  </div>

  <div class="row g-3">
    {{-- Rent --}}
    <div class="col-12 col-lg-6">
      <div class="sf-card">
        <h2><span class="sf-icon" style="background:#e0f2fe;color:#0369a1"><i class="bi bi-cash-coin"></i></span> Rent</h2>
        @if($pl['payments']->isEmpty())
          <div class="sf-muted">No rent recorded for {{ $period->label() }}. Add it on the Payments page when the customer pays.</div>
        @else
          <ul class="sf-list">
            @foreach($pl['payments'] as $p)
              @php
                [$bg, $fg, $word] = $payPill[$p->bf_status] ?? $payPill['pending'];
                if ($p->bf_status === 'paid' && $p->bf_days_late > 0) { [$bg, $fg, $word] = ['#fef3c7', '#b45309', 'Paid late']; }
              @endphp
              <li>
                <i class="bi bi-calendar-month fs-5" style="color:#0369a1"></i>
                <div>
                  <div class="fw-semibold">
                    Rent for {{ \Carbon\Carbon::createFromFormat('!Y-m', $p->month)->format('F Y') }}
                    <span class="sf-pill ms-1" style="background:{{ $bg }};color:{{ $fg }}">{{ $word }}</span>
                  </div>
                  <div class="sf-muted">
                    Due {{ $p->due_date?->format('d M') }}
                    @if($p->paid_date) · paid {{ $p->paid_date->format('d M Y') }}@endif
                    @if($p->bf_days_late > 0) · {{ $p->bf_days_late }} {{ $p->bf_days_late === 1 ? 'day' : 'days' }} {{ $p->bf_status === 'paid' ? 'late' : 'overdue' }}@endif
                    @if($p->rental?->customer?->name) · {{ $p->rental->customer->name }}@endif
                  </div>
                </div>
                <span class="amt">
                  LKR {{ Money::whole($p->paid_amount ?? $p->amount) }}
                  @if($p->bf_status === 'partial')<div class="small sf-muted fw-normal text-end">of {{ Money::whole($p->amount) }}</div>@endif
                </span>
              </li>
            @endforeach
          </ul>
        @endif
      </div>
    </div>

    {{-- Costs --}}
    <div class="col-12 col-lg-6">
      <div class="sf-card">
        <h2><span class="sf-icon" style="background:#fee2e2;color:#b91c1c"><i class="bi bi-receipt"></i></span> Costs</h2>
        @if($pl['expenses']->isEmpty())
          <div class="sf-muted">No repairs or other costs for {{ $period->label() }}.</div>
        @else
          <ul class="sf-list">
            @foreach($pl['expenses'] as $e)
              <li>
                <i class="bi {{ $catIcon[$e->bf_category] ?? 'bi-dot' }} fs-5" style="color:#b91c1c"></i>
                <div>
                  <div class="fw-semibold">{{ $e->part_name }}</div>
                  <div class="sf-muted">{{ $e->service_date->format('d M Y') }} · {{ $categories[$e->bf_category] ?? $e->bf_category }}</div>
                </div>
                <span class="amt">LKR {{ Money::whole($e->amount) }}</span>
              </li>
            @endforeach
          </ul>
          @if($r['finance_paid'] > 0)
            <div class="small sf-muted mt-2">Plus lease installments: LKR {{ Money::whole($r['finance_paid']) }}</div>
          @endif
        @endif
      </div>
    </div>

    {{-- Coming up --}}
    <div class="col-12">
      <div class="sf-card">
        <h2><span class="sf-icon" style="background:#fef3c7;color:#b45309"><i class="bi bi-calendar-event"></i></span> Coming up for this car</h2>
        <div class="row g-2">
          @forelse($renewals as $f)
            @php
              $isOverdue = $f['date_known'] && $f['due']->lt($today);
              $days = (int) $today->diffInDays($f['due']);
            @endphp
            <div class="col-12 col-md-4">
              <div class="p-3 rounded-3 h-100" style="background:{{ $isOverdue ? '#fef2f2' : '#f8fafc' }}">
                <div class="fw-bold"><i class="bi {{ $f['type'] === 'Insurance' ? 'bi-shield-check' : 'bi-card-text' }}"></i> {{ $f['type'] }} renewal</div>
                <div class="{{ $isOverdue ? 'sf-bad fw-semibold' : 'sf-muted' }}">
                  {{ $isOverdue ? 'Overdue since ' . $f['due']->format('d M Y') : $f['due']->format('d M Y') . ' · in ' . $days . ' days' }}
                </div>
                <div class="fw-bold mt-1">LKR {{ Money::whole($f['amount']) }}</div>
              </div>
            </div>
          @empty
          @endforelse
          <div class="col-12 col-md-4">
            <div class="p-3 rounded-3 h-100" style="background:{{ $service['overdue'] ? '#fef2f2' : '#f8fafc' }}">
              <div class="fw-bold"><i class="bi bi-wrench-adjustable"></i> Next service</div>
              @if($service['next'])
                <div class="{{ $service['overdue'] ? 'sf-bad fw-semibold' : 'sf-muted' }}">
                  @if($service['overdue'])
                    Overdue · was due {{ $service['next']->format('d M Y') }}
                  @else
                    {{ $service['next']->format('d M Y') }} · in {{ $service['days'] }} days
                  @endif
                </div>
              @else
                <div class="sf-muted">No service marked yet</div>
              @endif
              @if($service['last_date'])
                <div class="small sf-muted mt-1">
                  Last: {{ $service['last_date']->format('d M Y') }}@if($service['last_type']) · {{ $service['last_type'] }}@endif
                </div>
                @if($service['km_since'] !== null)
                  @php $kmPct = min(100, $service['km_since'] / max(1, $service['interval_km']) * 100); @endphp
                  <div class="sf-bar mt-1" style="height:8px"><div style="width:{{ $kmPct }}%;background:{{ $service['overdue'] ? '#dc2626' : ($kmPct >= 80 ? '#d97706' : '#059669') }}"></div></div>
                  <div class="small sf-muted">{{ number_format($service['km_since']) }} of {{ number_format($service['interval_km']) }} km driven</div>
                @endif
              @endif
              @if($service['newer_maintenance'])
                <div class="small mt-1" style="color:#b45309"><i class="bi bi-info-circle"></i> {{ \Carbon\Carbon::parse($service['newer_maintenance']->service_date)->format('d M Y') }} service is on Maintenance but not marked on DAGPS KM Logs.</div>
              @endif
              <a class="small" href="{{ route('gps-logs.index', ['vehicle_id' => $vehicle->id]) }}">Open DAGPS KM Logs <i class="bi bi-arrow-right"></i></a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="text-center my-4">
    <a class="btn btn-outline-primary rounded-pill px-4" href="{{ $route(['view' => 'full', 'year' => $period->year, 'month' => $period->month ?? '']) }}"><i class="bi bi-table"></i> Show full details</a>
  </div>
</div>
@endsection
