@extends('layouts.app')
@section('title', 'Business Finance · Savings funds')

@use('App\Services\BusinessFinance\Money')
@php
  $allVehicles = $vehicles;
  $canEdit = auth()->user()->isSuperAdmin();
  $totalSaved = $summary->sum('current');

  // Plain words for each fund.
  $meta = [
      'insurance' => ['bi-shield-check', '#2563eb', '#dbeafe', 'Insurance', 'Saves for each car\'s yearly insurance, so the renewal is ready when it is due.'],
      'licence'   => ['bi-card-text', '#7c3aed', '#ede9fe', 'Licence', 'Saves for each car\'s yearly revenue licence.'],
      'repairs'   => ['bi-wrench-adjustable', '#0891b2', '#cffafe', 'Service & repairs', 'Saves for planned services, tyres and batteries.'],
      'emergency' => ['bi-life-preserver', '#dc2626', '#fee2e2', 'Emergency', 'Never let this run out. Use it only when a car breaks down unexpectedly, then fill it back up.'],
      'growth'    => ['bi-rocket-takeoff', '#059669', '#dcfce7', 'Growth (next vehicle)', 'Saves the down payment for your next business vehicle.'],
  ];
  $kindWords = [
      'contribution' => ['Put in', 'sf-good', 'bi-plus-circle-fill'],
      'withdrawal' => ['Taken out', 'sf-bad', 'bi-dash-circle-fill'],
      'transfer_in' => ['Moved in', 'sf-good', 'bi-arrow-left-right'],
      'transfer_out' => ['Moved out', 'sf-bad', 'bi-arrow-left-right'],
  ];
  $free = $businessCash['free'] ?? null;
@endphp

@section('content')
@include('business-finance.partials.simple-styles')
<style>
  .sf-fund .name { font-size: 1.1rem; font-weight: 800; }
  .sf-fund .bal { font-size: 1.7rem; font-weight: 800; letter-spacing: -.02em; white-space: nowrap; }
  .sf-fund .bal small { font-size: .5em; color: var(--muted); font-weight: 700; margin-right: .2rem; }
  .sf-fund .btn { border-radius: 999px; font-weight: 600; }
  .sf-act { display: flex; flex-wrap: wrap; gap: .5rem; }
  .sf-act input { display: none; }
  .sf-act label { cursor: pointer; border: 2px solid var(--line); border-radius: 1rem; padding: .7rem 1rem; flex: 1 1 200px; background: #fff; }
  .sf-act label b { display: block; }
  .sf-act input:checked + label { border-color: #1d4ed8; background: #eff6ff; }
  .sf-step { font-size: .8rem; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
</style>

<div class="bf-page sf">
  @include('business-finance.partials.header')

  {{-- What this page is --}}
  <section class="sf-hero">
    <div class="row g-3 align-items-center">
      <div class="col-12 col-lg-7">
        <h1><i class="bi bi-piggy-bank"></i> Savings funds</h1>
        <div class="sub mt-1">
          Think of each fund as a separate envelope of business money kept for one job.
          Putting money into an envelope is <b>not</b> spending it. It is still business money, just kept aside so it is there when a bill comes.
        </div>
      </div>
      <div class="col-6 col-lg-{{ $free !== null ? 2 : 5 }}">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-safe"></i> Saved in all funds</div>
          <div class="val"><small>LKR</small>{{ Money::whole($totalSaved) }}</div>
        </div>
      </div>
      @if($free !== null)
        <div class="col-6 col-lg-3">
          <div class="sf-stat result">
            <div class="lbl"><i class="bi bi-wallet2"></i> Business cash not in a fund</div>
            <div class="val {{ $free >= 0 ? 'sf-good' : 'sf-bad' }}"><small>LKR</small>{{ Money::whole($free) }}</div>
            <div class="small sf-muted">{{ $free > 0 ? 'You can move this into the funds below.' : 'Nothing free to save yet. Record the rent you receive first.' }}</div>
          </div>
        </div>
      @endif
    </div>
  </section>

  @if(session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
  @endif

  {{-- One card per fund --}}
  <div class="row g-3">
    @foreach($summary as $line)
      @php
        $fund = $line['fund'];
        [$icon, $color, $soft, $name, $purpose] = $meta[$fund->key] ?? ['bi-cash-stack', '#475569', '#f1f5f9', $fund->name, ''];
        $g = $goals[$fund->key] ?? ['goal' => null, 'per_month' => null, 'next' => null, 'goal_note' => null];
        $bal = $line['current'];
        $pct = $g['goal'] ? min(100, max(0, $bal) / $g['goal'] * 100) : null;
        $short = $g['goal'] ? max(0, $g['goal'] - max(0, $bal)) : 0;
      @endphp
      <div class="col-12 col-md-6 col-xl-4">
        <div class="sf-card sf-fund d-flex flex-column">
          <div class="d-flex align-items-center gap-2 mb-2">
            <span class="sf-icon" style="background:{{ $soft }};color:{{ $color }}"><i class="bi {{ $icon }}"></i></span>
            <span class="name">{{ $name }}</span>
            @if($fund->key === 'emergency' && $short > 0)
              <span class="sf-pill sf-bad ms-auto"><i class="bi bi-exclamation-triangle"></i> Too low</span>
            @elseif($pct !== null && $pct >= 100)
              <span class="sf-pill sf-good ms-auto"><i class="bi bi-check-circle"></i> Ready</span>
            @endif
          </div>
          <div class="sf-muted mb-3">{{ $purpose }}</div>

          <div class="sf-muted">In this fund now</div>
          <div class="bal {{ $bal < 0 ? 'sf-bad' : '' }}"><small>LKR</small>{{ Money::whole($bal) }}</div>

          @if($g['goal'])
            <div class="sf-bar my-2"><div style="width:{{ $pct }}%;background:{{ $color }}"></div></div>
            <div class="d-flex justify-content-between small">
              <span class="sf-muted">Goal: <b class="text-body">LKR {{ Money::whole($g['goal']) }}</b></span>
              <span class="sf-muted">{{ $short > 0 ? 'LKR ' . Money::whole($short) . ' to go' : 'Goal reached' }}</span>
            </div>
            @if($g['goal_note'])<div class="small sf-muted">{{ $g['goal_note'] }}</div>@endif
          @else
            <div class="small sf-muted mt-2">No goal yet.</div>
          @endif

          @if($g['next'])
            <div class="small mt-2 p-2 rounded-3" style="background:#f8fafc">
              <i class="bi bi-calendar-event"></i> Next bill: <b>{{ $g['next']['label'] }}</b> · {{ $g['next']['vehicle'] }} ·
              {{ $g['next']['overdue'] ? 'overdue' : $g['next']['due']->format('M Y') }} · LKR {{ Money::whole($g['next']['amount']) }}
            </div>
          @endif

          @if($short > 0 && $g['per_month'])
            <div class="small mt-2"><i class="bi bi-lightbulb" style="color:#d97706"></i> Put in about <b>LKR {{ Money::whole($g['per_month']) }}</b> a month.</div>
          @endif

          @if($canEdit)
            <div class="d-flex gap-2 mt-auto pt-3">
              <button type="button" class="btn btn-sm btn-primary flex-fill js-act" data-type="contribution" data-fund="{{ $fund->id }}"><i class="bi bi-plus-lg"></i> Put money in</button>
              <button type="button" class="btn btn-sm btn-outline-secondary flex-fill js-act" data-type="withdrawal" data-fund="{{ $fund->id }}" @disabled($bal <= 0)><i class="bi bi-dash-lg"></i> Use for a bill</button>
            </div>
          @endif
        </div>
      </div>
    @endforeach
  </div>

  {{-- Simple form --}}
  @if($canEdit)
    <div class="sf-card mt-4" id="move-form">
      <h2><span class="sf-icon" style="background:#eff6ff;color:#1d4ed8"><i class="bi bi-pencil-square"></i></span> Record money in or out of a fund</h2>
      <form method="post" action="{{ route('business-finance.reserves.movements.store') }}">
        @csrf
        <div class="sf-step mb-2">1 · What happened?</div>
        <div class="sf-act mb-3">
          <input type="radio" name="type" value="contribution" id="t-in" @checked(old('type', 'contribution') === 'contribution')>
          <label for="t-in"><b><i class="bi bi-plus-circle sf-good"></i> I put money into a fund</b><span class="sf-muted">Saving from business cash</span></label>
          <input type="radio" name="type" value="withdrawal" id="t-out" @checked(old('type') === 'withdrawal')>
          <label for="t-out"><b><i class="bi bi-dash-circle sf-bad"></i> I used fund money for a bill</b><span class="sf-muted">e.g. paid insurance or a breakdown repair</span></label>
          <input type="radio" name="type" value="transfer" id="t-move" @checked(old('type') === 'transfer')>
          <label for="t-move"><b><i class="bi bi-arrow-left-right"></i> I moved money between funds</b><span class="sf-muted">e.g. growth → emergency</span></label>
        </div>

        <div class="sf-step mb-2">2 · Details</div>
        <div class="row g-2 align-items-end">
          <div class="col-12 col-md-4">
            <label class="form-label small fw-semibold" for="m-fund"><span class="js-lbl-fund">Which fund?</span></label>
            <select id="m-fund" name="reserve_fund_id" class="form-select" required>
              @foreach($summary as $line)
                <option value="{{ $line['fund']->id }}" @selected((int) old('reserve_fund_id') === $line['fund']->id)>{{ $meta[$line['fund']->key][3] ?? $line['fund']->name }} (LKR {{ Money::whole($line['current']) }})</option>
              @endforeach
            </select>
          </div>
          <div class="col-12 col-md-4 js-only-transfer">
            <label class="form-label small fw-semibold" for="m-to">Move it to</label>
            <select id="m-to" name="to_fund_id" class="form-select">
              <option value="">Choose a fund</option>
              @foreach($summary as $line)
                <option value="{{ $line['fund']->id }}" @selected((int) old('to_fund_id') === $line['fund']->id)>{{ $meta[$line['fund']->key][3] ?? $line['fund']->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold" for="m-amount">Amount (LKR)</label>
            <input id="m-amount" type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('amount') }}" required>
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold" for="m-date">Date</label>
            <input id="m-date" type="date" name="date" class="form-control" value="{{ old('date', now()->toDateString()) }}" required>
          </div>
          <div class="col-12 col-md-6 js-only-withdrawal">
            <label class="form-label small fw-semibold" for="m-link">Which bill did it pay? <span class="sf-muted fw-normal">(optional, from Maintenance)</span></label>
            <select id="m-link" name="vehicle_maintenance_id" class="form-select">
              <option value="">Not linked</option>
              @foreach($linkablePayments as $e)
                <option value="{{ $e->id }}" @selected((int) old('vehicle_maintenance_id') === $e->id)>
                  {{ $e->service_date->format('d M Y') }} · {{ $vehicles->firstWhere('id', $e->vehicle_id)?->plate_no }} · {{ $e->part_name }} · LKR {{ Money::whole($e->amount) }}
                </option>
              @endforeach
            </select>
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold" for="m-vehicle">Car <span class="sf-muted fw-normal">(optional)</span></label>
            <select id="m-vehicle" name="vehicle_id" class="form-select">
              <option value="">Any</option>
              @foreach($vehicles as $v)
                <option value="{{ $v->id }}" @selected((int) old('vehicle_id') === $v->id)>{{ $v->plate_no }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-6 col-md-4">
            <label class="form-label small fw-semibold" for="m-note">Note <span class="sf-muted fw-normal">(optional)</span></label>
            <input id="m-note" type="text" name="note" maxlength="255" class="form-control" value="{{ old('note') }}">
          </div>
        </div>
        <div class="d-flex gap-2 mt-3">
          <button class="btn btn-primary rounded-pill px-4"><i class="bi bi-check-lg"></i> Save</button>
          <button type="reset" class="btn btn-outline-secondary rounded-pill px-4">Cancel</button>
        </div>
        <div class="small sf-muted mt-2">
          Paying a bill from a fund? Also record the bill itself on the <b>Maintenance</b> page as usual. The fund entry only shows where the money came from, so the cost is never counted twice.
        </div>
      </form>
    </div>
  @endif

  {{-- Recent activity --}}
  <div class="sf-card mt-4">
    <h2><span class="sf-icon" style="background:#f1f5f9;color:#475569"><i class="bi bi-clock-history"></i></span> Recent fund activity</h2>
    @if($movements->isEmpty())
      <div class="sf-muted">Nothing recorded yet. When rent comes in, start by putting some money into the <b>Emergency</b> fund.</div>
    @else
      <ul class="sf-list">
        @foreach($movements as $m)
          @php
            [$word, $cls, $ic] = $kindWords[$m->type] ?? [$m->type, '', 'bi-dot'];
            $fname = $meta[$m->fund?->key][3] ?? $m->fund?->name;
          @endphp
          <li>
            <i class="bi {{ $ic }} {{ $cls }} fs-5"></i>
            <div>
              <div class="fw-semibold">{{ $word }} · {{ $fname }}</div>
              <div class="sf-muted">
                {{ $m->date->format('d M Y') }}
                @if($m->vehicle) · {{ $m->vehicle->plate_no }} @endif
                @if($m->maintenance) · paid {{ $m->maintenance->part_name }} @endif
                @if($m->note) · {{ $m->note }} @endif
              </div>
            </div>
            <span class="amt {{ Money::signClass($m->signedAmount()) }}">{{ $m->signedAmount() >= 0 ? '+' : '−' }} LKR {{ Money::whole(abs($m->signedAmount())) }}</span>
          </li>
        @endforeach
      </ul>
    @endif
  </div>

  <div class="text-center my-4">
    <a class="btn btn-outline-primary rounded-pill px-4" href="{{ route('business-finance.reserves.index', ['view' => 'full']) }}">
      <i class="bi bi-table"></i> Show full details, settings and delete
    </a>
  </div>
</div>

@if($canEdit)
<script>
  (function () {
    const form = document.getElementById('move-form');
    const fund = document.getElementById('m-fund');
    const lbl = form.querySelector('.js-lbl-fund');
    const words = { contribution: 'Put it into which fund?', withdrawal: 'Took it from which fund?', transfer: 'Move from which fund?' };

    function sync() {
      const type = form.querySelector('input[name=type]:checked').value;
      form.querySelectorAll('.js-only-transfer').forEach(el => el.hidden = type !== 'transfer');
      form.querySelectorAll('.js-only-withdrawal').forEach(el => el.hidden = type !== 'withdrawal');
      document.getElementById('m-to').required = type === 'transfer';
      lbl.textContent = words[type];
    }
    form.querySelectorAll('input[name=type]').forEach(r => r.addEventListener('change', sync));
    form.querySelector('form').addEventListener('reset', () => setTimeout(sync));
    sync();

    document.querySelectorAll('.js-act').forEach(btn => btn.addEventListener('click', () => {
      form.querySelector(`input[name=type][value=${btn.dataset.type}]`).checked = true;
      fund.value = btn.dataset.fund;
      sync();
      form.scrollIntoView({ behavior: 'smooth', block: 'start' });
      document.getElementById('m-amount').focus({ preventScroll: true });
    }));
  })();
</script>
@endif
@endsection
