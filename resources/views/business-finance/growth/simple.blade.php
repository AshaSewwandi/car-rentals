@extends('layouts.app')
@section('title', 'Business Finance · Grow the business')

@use('App\Services\BusinessFinance\Money')
@php
  $canEdit = auth()->user()->isSuperAdmin();
  $rows = $analysis['rows'];
  $carColors = ['#257de0', '#f47230', '#00b894', '#6a4ce2', '#ec4647'];

  $saved = (float) ($growth['balance'] ?? 0);
  $fundTarget = $growth['fund']->monthly_target ?? null;
  $savingPerMonth = $fundTarget !== null
      ? (float) $fundTarget
      : ($analysis['saving_months'] > 0 ? max(0, $analysis['avg_monthly_cash_kept']) : null);

  $fullUrl = route('business-finance.growth.index', ['view' => 'full']);
  $statusPill = ['planning' => ['#dbeafe', '#1d4ed8', 'Saving for it'], 'purchased' => ['#dcfce7', '#047857', 'Bought'], 'cancelled' => ['#f1f5f9', '#475569', 'Cancelled']];
@endphp

@section('content')
@include('business-finance.partials.simple-styles')
<style>
  .sf-steps { display: flex; flex-wrap: wrap; gap: .5rem; align-items: stretch; }
  .sf-steps .st { flex: 1 1 180px; display: flex; gap: .6rem; align-items: flex-start; background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.18); border-radius: 1rem; padding: .8rem 1rem; }
  .sf-steps .n { flex: 0 0 26px; height: 26px; border-radius: 50%; background: #fff; color: #1d4ed8; font-weight: 800; font-size: .85rem; display: flex; align-items: center; justify-content: center; }
  .sf-steps b { display: block; font-size: .95rem; line-height: 1.3; }
  .sf-steps small { display: block; font-size: .82rem; color: rgba(255,255,255,.8); margin-top: .15rem; }
  .sf-answer { border-radius: 1rem; padding: 1rem; height: 100%; }
  .sf-answer .q { font-size: .85rem; font-weight: 700; color: var(--muted); }
  .sf-answer .a { font-size: 1.25rem; font-weight: 800; margin: .2rem 0; }
</style>

<div class="bf-page sf">
  @include('business-finance.partials.header')

  {{-- How growing works --}}
  <section class="sf-hero">
    <h1><i class="bi bi-rocket-takeoff"></i> Grow the business</h1>
    <div class="sub mt-1 mb-3">Buy the next vehicle with money the business makes, not personal money.</div>
    {{-- Steps and the two money boxes share one row, all the same height. --}}
    <div class="row g-2 align-items-stretch">
      <div class="col-12 col-lg-7">
        <div class="sf-steps h-100">
          <div class="st"><span class="n">1</span><div><b>Save the down payment</b><small>Put money into the Growth fund each month.</small></div></div>
          <div class="st"><span class="n">2</span><div><b>Buy on finance</b><small>When the fund is full, buy the vehicle.</small></div></div>
          <div class="st"><span class="n">3</span><div><b>Rent pays the installment</b><small>The new car's rent covers its own lease.</small></div></div>
        </div>
      </div>
      <div class="col-6 col-lg-2">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-piggy-bank"></i> Saved so far</div>
          <div class="val"><small>LKR</small>{{ Money::whole($saved) }}</div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="sf-stat result">
          <div class="lbl"><i class="bi bi-calendar-check"></i> Saving each month</div>
          @if($savingPerMonth !== null && $savingPerMonth > 0)
            <div class="val sf-good"><small>LKR</small>{{ Money::whole($savingPerMonth) }}</div>
            <div class="small sf-muted">{{ $fundTarget !== null ? 'Your monthly target' : 'What the business kept on average' }}</div>
          @else
            <div class="val" style="font-size:1.3rem">Not yet</div>
            <div class="small sf-muted">Set a monthly amount on the Growth fund once rent is coming in.</div>
          @endif
        </div>
      </div>
    </div>
  </section>

  @if(session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger py-2">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

  {{-- Your next vehicle --}}
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 mb-2">
    <div class="sf-section m-0">Your next vehicle</div>
    @if($canEdit)
      <button class="btn btn-primary rounded-pill px-3" type="button" data-bs-toggle="collapse" data-bs-target="#new-plan"><i class="bi bi-plus-lg"></i> Plan a new vehicle</button>
    @endif
  </div>

  @if($canEdit)
    <div class="collapse {{ $errors->any() && old('_form') === 'new-plan' ? 'show' : '' }} mb-3" id="new-plan">
      <div class="sf-card">
        <div class="sf-muted mb-2">Enter the numbers from the leasing company's quote. You can change them later.</div>
        <form method="post" action="{{ route('business-finance.growth.plans.store') }}">
          @csrf
          <input type="hidden" name="_form" value="new-plan">
          @include('business-finance.growth.plan-fields', ['plan' => null])
          <div class="d-flex gap-2 mt-3">
            <button class="btn btn-primary rounded-pill px-4"><i class="bi bi-check-lg"></i> Save plan</button>
            <button type="button" class="btn btn-outline-secondary rounded-pill px-4" onclick="this.form.reset()" data-bs-toggle="collapse" data-bs-target="#new-plan">Cancel</button>
          </div>
        </form>
      </div>
    </div>
  @endif

  @forelse($plans->where('status', '!=', 'cancelled') as $plan)
    @php
      $e = $evaluations[$plan->id];
      $left = $e['monthly_left_with_finance'];
      [$pbg, $pfg, $plabel] = $statusPill[$plan->status] ?? $statusPill['planning'];
    @endphp
    <div class="sf-card mb-3">
      <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="sf-icon" style="background:#dcfce7;color:#059669"><i class="bi bi-car-front"></i></span>
        <span class="fw-bold fs-5">{{ $plan->name }}</span>
        <span class="sf-pill" style="background:{{ $pbg }};color:{{ $pfg }}">{{ $plabel }}</span>
        @if($plan->vehicle)<span class="sf-muted">{{ $plan->vehicle->plate_no }}</span>@endif
        <a class="ms-auto small" href="{{ $fullUrl }}">Edit, buy or delete <i class="bi bi-arrow-right"></i></a>
      </div>

      <div class="row g-3">
        {{-- Q1: can the rent pay for it? --}}
        <div class="col-12 col-md-6">
          <div class="sf-answer" style="background:{{ $left >= 0 ? '#f0fdf4' : '#fef2f2' }}">
            <div class="q">Will its rent pay for it?</div>
            @if($left >= 0)
              <div class="a sf-good"><i class="bi bi-check-circle-fill"></i> Yes</div>
              <div>After the installment, repairs, insurance and licence, about <b>LKR {{ Money::whole($left) }}</b> is left each month.</div>
            @else
              <div class="a sf-bad"><i class="bi bi-x-circle-fill"></i> Not quite</div>
              <div>It would cost <b>LKR {{ Money::whole(abs($left)) }}</b> more each month than it earns. You would need rent of at least <b>LKR {{ Money::whole($e['break_even_rent']) }}</b>, a bigger down payment, or a longer loan.</div>
            @endif
            <div class="small sf-muted mt-2">Rent LKR {{ Money::whole($plan->expected_monthly_rent) }} − installment LKR {{ Money::whole($plan->monthly_installment) }} − running costs LKR {{ Money::whole($e['running'] + $e['insurance_month'] + $e['licence_month']) }}</div>
          </div>
        </div>

        {{-- Q2: saving or paying off --}}
        <div class="col-12 col-md-6">
          <div class="sf-answer" style="background:#f8fafc">
            @if($plan->status === 'purchased')
              @php $paidPct = $plan->installment_months > 0 ? round($e['paid_count'] / $plan->installment_months * 100) : 0; @endphp
              <div class="q">Paying off the loan</div>
              <div class="a">{{ $e['paid_count'] }} of {{ $plan->installment_months }} paid</div>
              <div class="sf-bar my-2"><div style="width:{{ $paidPct }}%;background:#059669"></div></div>
              <div class="small">LKR {{ Money::whole($e['balance_left']) }} still to pay @if($e['finance_end'])· last one {{ $e['finance_end']->format('M Y') }}@endif</div>
              @if($canEdit)
                <form method="post" action="{{ route('business-finance.growth.installments.store', $plan) }}" class="d-flex flex-wrap gap-2 align-items-end mt-2">
                  @csrf
                  <div><label class="form-label small mb-0">Paid on</label><input type="date" name="date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required></div>
                  <div><label class="form-label small mb-0">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" style="max-width:140px" value="{{ $plan->monthly_installment }}" required></div>
                  <button class="btn btn-success btn-sm rounded-pill px-3">Record installment</button>
                </form>
              @endif
            @else
              <div class="q">When can I buy it?</div>
              @if($e['remaining_to_save'] <= 0)
                <div class="a sf-good"><i class="bi bi-check-circle-fill"></i> Now</div>
                <div>The Growth fund has the full down payment of LKR {{ Money::whole($plan->down_payment) }}.</div>
              @elseif($e['ready_date'])
                <div class="a">{{ $e['ready_date']->format('F Y') }}</div>
                <div>About {{ $e['months_to_save'] }} {{ $e['months_to_save'] === 1 ? 'month' : 'months' }} more, saving LKR {{ Money::whole($e['saving_rate']) }} a month.</div>
              @else
                <div class="a" style="color:#d97706"><i class="bi bi-hourglass"></i> Not yet known</div>
                <div>Start saving into the Growth fund each month and this will show a date.</div>
              @endif
              <div class="sf-bar my-2"><div style="width:{{ $e['saved_pct'] }}%;background:#1d4ed8"></div></div>
              <div class="small">LKR {{ Money::whole($e['saved']) }} saved of LKR {{ Money::whole($plan->down_payment) }} down payment</div>
            @endif
          </div>
        </div>
      </div>
    </div>
  @empty
    <div class="sf-card text-center mb-3">
      <div class="fs-1">🚗</div>
      <div class="fw-bold">No vehicle planned yet</div>
      <div class="sf-muted">
        When you have a quote, click <b>Plan a new vehicle</b> and enter the price, down payment and monthly installment.
        This page will then tell you if the rent can pay for it and when you can buy it.
      </div>
    </div>
  @endforelse

  {{-- How your cars are doing --}}
  <div class="sf-section">How your cars are doing</div>
  <div class="sf-muted mb-2">
    Average per month over {{ $analysis['period']->label() }}.
    @if($analysis['history'])
      <span class="sf-pill" style="background:#f1f5f9;color:#475569"><i class="bi bi-clock-history"></i> From before the fresh start</span>
      These are old figures. They help you see which car costs most, but are not your new results.
    @endif
  </div>
  <div class="row g-3">
    @foreach($rows as $i => $r)
      @php
        $profit = $r['profit'];
        $collect = $r['collection_rate'] !== null ? (int) round($r['collection_rate']) : null;
        $tip = match (true) {
            $r['months'] === 0 => 'Not in the business during this time.',
            $collect !== null && $collect < 60 => 'Rent is the main problem: only ' . $collect . '% of the expected rent was received. Collect rent on time.',
            $r['rent'] > 0 && $r['running'] > $r['rent'] * 0.4 => 'Repairs take a big share of the rent. Check if this car needs a full fix or a higher rent.',
            $profit < 0 => 'Costs are higher than the rent.',
            default => 'Doing well. Keep collecting rent on time.',
        };
      @endphp
      <div class="col-12 col-md-4">
        <div class="sf-card sf-car" style="--car: {{ $carColors[$i % count($carColors)] }}">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <a class="plate text-body" href="{{ route('business-finance.vehicles.show', $r['vehicle']) }}">{{ $r['vehicle']->plate_no }}</a>
            @if($r['months'] > 0)
              <span class="sf-pill {{ $profit >= 0 ? 'sf-good' : 'sf-bad' }}"><i class="bi {{ $profit >= 0 ? 'bi-arrow-up-right' : 'bi-arrow-down-right' }}"></i> {{ $profit >= 0 ? 'Making money' : 'Losing money' }}</span>
            @endif
          </div>
          <div class="sf-muted">Profit a month</div>
          <div class="sf-big {{ $profit >= 0 ? 'sf-good' : 'sf-bad' }}"><small>LKR</small>{{ Money::whole($profit) }}</div>
          @if($collect !== null)
            <div class="d-flex justify-content-between small mt-2"><span class="sf-muted">Rent received</span><span>{{ $collect }}% of expected</span></div>
            <div class="sf-bar"><div style="width:{{ min(100, $collect) }}%;background:{{ $collect >= 80 ? '#059669' : ($collect >= 50 ? '#d97706' : '#dc2626') }}"></div></div>
          @endif
          <div class="row-stat mt-2"><span class="sf-muted">Rent a month</span><b>LKR {{ Money::whole($r['rent']) }}</b></div>
          <div class="row-stat"><span class="sf-muted">Repairs a month</span><b>LKR {{ Money::whole($r['running']) }}</b></div>
          <div class="small mt-2 p-2 rounded-3" style="background:#fffbeb"><i class="bi bi-lightbulb" style="color:#d97706"></i> {{ $tip }}</div>
        </div>
      </div>
    @endforeach
  </div>

  <div class="text-center my-4">
    <a class="btn btn-outline-primary rounded-pill px-4" href="{{ $fullUrl }}"><i class="bi bi-table"></i> Show full details</a>
  </div>

  <div class="sf-muted small mb-3">
    These are estimates from your past results and the numbers you enter. Check the final loan terms with the leasing company, and ask your accountant about tax and how to record the vehicle, before you commit.
  </div>
</div>
@endsection
