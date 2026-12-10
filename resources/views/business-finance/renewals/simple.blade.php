@extends('layouts.app')
@section('title', 'Business Finance · Insurance & Licence')

@use('App\Services\BusinessFinance\Money')
@php
  $allVehicles = $vehicles;
  $canEdit = auth()->user()->isSuperAdmin();
  $today = now()->startOfDay();
  $carColors = ['#257de0', '#f47230', '#00b894', '#6a4ce2', '#ec4647'];

  // The next renewal of each kind for each car (forecast is sorted by date).
  $next = [];
  foreach ($forecast as $f) {
      $next[$f['vehicle']->id][strtolower($f['type'])] ??= $f;
  }
  $overdue = $forecast->filter(fn ($f) => $f['date_known'] && $f['due']->lt($today));
  $soon = $forecast->filter(fn ($f) => !$f['due']->lt($today) && $f['due']->lte($today->copy()->addDays(60)));
  $yearTotal = $vehicles->sum(fn ($v) => $v->bf_settings['insurance_premium'] + $v->bf_settings['licence_annual_cost']);

  $status = function (?array $f) use ($today) {
      if (!$f) return ['#f1f5f9', '#475569', 'bi-dash-circle', 'Not in the next 12 months'];
      if ($f['date_known'] && $f['due']->lt($today)) return ['#fee2e2', '#b91c1c', 'bi-exclamation-octagon-fill', 'Overdue since ' . $f['due']->format('d M Y')];
      $days = (int) $today->diffInDays($f['due']);
      if ($days <= 45) return ['#fef3c7', '#b45309', 'bi-alarm', 'Due in ' . $days . ' days · ' . $f['due']->format('d M Y')];
      return ['#dcfce7', '#047857', 'bi-check-circle-fill', 'OK until ' . $f['due']->format('d M Y')];
  };
  $lastPaid = fn ($vehicleId, $cat) => $history->first(fn ($e) => $e->vehicle_id === $vehicleId && $e->bf_category === $cat);
@endphp

@section('content')
@include('business-finance.partials.simple-styles')
<style>
  .sf-ren { border: 1px solid var(--line); border-radius: .9rem; padding: .8rem; margin-top: .6rem; }
  .sf-ren .t { font-weight: 800; display: flex; align-items: center; gap: .4rem; }
  .sf-ren .st { display: inline-flex; align-items: center; gap: .3rem; border-radius: 999px; padding: .15rem .6rem; font-size: .8rem; font-weight: 700; }
</style>

<div class="bf-page sf">
  @include('business-finance.partials.header')

  <section class="sf-hero">
    <h1><i class="bi bi-shield-check"></i> Insurance &amp; licence</h1>
    <div class="sub mt-1 mb-3">Every car needs insurance and a revenue licence each year. This page shows what is due, and lets you mark a renewal as done.</div>
    <div class="row g-2 align-items-stretch">
      <div class="col-6 col-lg-3">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-exclamation-octagon"></i> Overdue</div>
          <div class="val">{{ $overdue->count() }}</div>
          <div class="small" style="opacity:.8">{{ $overdue->isEmpty() ? 'All up to date' : 'Renew, or update the date if done' }}</div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-alarm"></i> Due in the next 60 days</div>
          <div class="val">{{ $soon->count() }}</div>
          <div class="small" style="opacity:.8">LKR {{ Money::whole($soon->sum('amount')) }}</div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-calendar3"></i> Cost for a full year</div>
          <div class="val"><small>LKR</small>{{ Money::whole($yearTotal) }}</div>
          <div class="small" style="opacity:.8">About LKR {{ Money::whole($yearTotal / 12) }} a month</div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="sf-stat result">
          <div class="lbl"><i class="bi bi-piggy-bank"></i> Saved for these</div>
          <div class="val"><small>LKR</small>{{ Money::whole(($funds['insurance']['current'] ?? 0) + ($funds['licence']['current'] ?? 0)) }}</div>
          <div class="small sf-muted">Insurance {{ Money::whole($funds['insurance']['current'] ?? 0) }} · Licence {{ Money::whole($funds['licence']['current'] ?? 0) }}</div>
        </div>
      </div>
    </div>
  </section>

  @if(session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger py-2">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

  @if($overdue->isNotEmpty())
    <div class="alert alert-warning py-2 small"><i class="bi bi-info-circle"></i> If you have already renewed an <b>overdue</b> one, click <b>Mark as renewed</b> and enter the new expiry date. The warning then goes away.</div>
  @endif

  <div class="row g-3">
    @foreach($vehicles as $i => $v)
      @php $s = $v->bf_settings; @endphp
      <div class="col-12 col-lg-4">
        <div class="sf-card sf-car" style="--car: {{ $carColors[$i % count($carColors)] }}">
          <div class="plate mb-1">{{ $v->plate_no }}</div>
          <div class="sf-muted">Rent target LKR {{ Money::whole($s['monthly_rent_target']) }} a month</div>

          @foreach(['insurance' => ['Insurance', 'bi-shield-check', $s['insurance_premium']], 'licence' => ['Licence', 'bi-card-text', $s['licence_annual_cost']]] as $key => [$name, $icon, $yearly])
            @php
              $f = $next[$v->id][$key] ?? null;
              [$bg, $fg, $sIcon, $sText] = $status($f);
              $last = $lastPaid($v->id, $key);
              $formId = "renew-{$v->id}-{$key}";
              $base = $f['due'] ?? now();
            @endphp
            <div class="sf-ren">
              <div class="d-flex justify-content-between align-items-center">
                <span class="t"><i class="bi {{ $icon }}"></i> {{ $name }}</span>
                <b>LKR {{ Money::whole($yearly) }}<span class="sf-muted fw-normal">/yr</span></b>
              </div>
              <span class="st mt-2" style="background:{{ $bg }};color:{{ $fg }}"><i class="bi {{ $sIcon }}"></i> {{ $sText }}</span>
              @if($f && !$f['date_known'])
                <div class="small sf-muted mt-1">No exact date saved, so this uses the usual renewal month.</div>
              @endif
              @if($last)
                <div class="small sf-muted mt-1">Last paid {{ $last->service_date->format('d M Y') }} · LKR {{ Money::whole($last->amount) }}</div>
              @endif

              @if($canEdit)
                <div><button class="btn btn-sm btn-outline-primary rounded-pill mt-2" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $formId }}"><i class="bi bi-check2-circle"></i> Mark as renewed</button></div>
                <div class="collapse" id="{{ $formId }}">
                  <form method="post" action="{{ route('business-finance.renewals.renewed', $v->id) }}" class="mt-2 p-2 rounded-3" style="background:#f8fafc">
                    @csrf
                    <input type="hidden" name="type" value="{{ $key }}">
                    <div class="row g-2">
                      <div class="col-6"><label class="form-label small mb-0">Paid on</label><input type="date" name="paid_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required></div>
                      <div class="col-6"><label class="form-label small mb-0">Amount paid</label><input type="number" step="0.01" min="0" name="amount" class="form-control form-control-sm" value="{{ $yearly }}"></div>
                      <div class="col-12"><label class="form-label small mb-0">New expiry date</label><input type="date" name="new_expiry" class="form-control form-control-sm" value="{{ ($base->lt(now()) ? now() : $base)->copy()->addYear()->toDateString() }}" required></div>
                      <div class="col-12">
                        <div class="form-check small"><input class="form-check-input" type="checkbox" name="record_cost" value="1" id="{{ $formId }}-c" checked><label class="form-check-label" for="{{ $formId }}-c">Add this payment to the costs <span class="sf-muted">(untick if you already entered it on Maintenance)</span></label></div>
                        <div class="form-check small"><input class="form-check-input" type="checkbox" name="from_fund" value="1" id="{{ $formId }}-f" @checked(($funds[$key]['current'] ?? 0) > 0)><label class="form-check-label" for="{{ $formId }}-f">Paid from the {{ $name }} savings fund <span class="sf-muted">(LKR {{ Money::whole($funds[$key]['current'] ?? 0) }} in it)</span></label></div>
                      </div>
                    </div>
                    <div class="d-flex gap-2 mt-2">
                      <button class="btn btn-primary btn-sm rounded-pill px-3">Save</button>
                      <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="this.form.reset()" data-bs-toggle="collapse" data-bs-target="#{{ $formId }}">Cancel</button>
                    </div>
                  </form>
                </div>
              @endif
            </div>
          @endforeach
        </div>
      </div>
    @endforeach
  </div>

  <div class="text-center my-4">
    <a class="btn btn-outline-primary rounded-pill px-4" href="{{ route('business-finance.renewals.index', ['view' => 'full']) }}">
      <i class="bi bi-table"></i> Show full details, change amounts, add or remove a car
    </a>
  </div>
</div>
@endsection
