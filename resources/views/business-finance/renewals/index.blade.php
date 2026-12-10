@extends('layouts.app')
@section('title', 'Business Finance · Insurance & Licence')

@use('App\Services\BusinessFinance\Money')
@php
  $allVehicles = $vehicles;
  $canEdit = auth()->user()->isSuperAdmin();
  $monthName = fn ($m) => \Carbon\Carbon::create(null, $m, 1)->format('F');
  $totals = [
      'target' => $vehicles->sum(fn ($v) => $v->bf_settings['monthly_rent_target']),
      'premium' => $vehicles->sum(fn ($v) => $v->bf_settings['insurance_premium']),
      'licence' => $vehicles->sum(fn ($v) => $v->bf_settings['licence_annual_cost']),
  ];
@endphp

@section('content')
<div class="bf-page">
  @include('business-finance.partials.header')

  <div class="mb-2"><a href="{{ route('business-finance.renewals.index') }}" class="btn btn-outline-primary btn-sm">← Simple view</a></div>
  <h5 class="mb-1">Insurance, licence &amp; rent targets</h5>
  <div class="bf-scope mb-3">
    Management P&amp;L spreads each annual cost evenly: premium ÷ 12 and licence ÷ 12 per month.
    The actual renewal payment shows in Cash View only, so it is not subtracted twice.
  </div>

  <div class="bf-card mb-3">
    <div class="card-header px-3 py-2">Per-vehicle settings</div>
    <div class="table-responsive">
      <table class="table bf-table mb-0">
        <thead>
          <tr>
            <th>Vehicle</th>
            <th class="bf-num">Monthly rent target</th><th class="bf-num">Annual target</th>
            <th class="bf-num">Insurance premium</th><th>Insurance renews</th><th class="bf-num">Monthly allocation</th>
            <th class="bf-num">Licence (annual)</th><th>Licence renews</th><th class="bf-num">Monthly allocation</th>
            @if($canEdit)<th></th>@endif
          </tr>
        </thead>
        <tbody>
          @foreach($vehicles as $v)
            @php $s = $v->bf_settings; @endphp
            <tr>
              <td class="fw-semibold">{{ $v->plate_no }} @unless($s['customised'])<span class="badge text-bg-light border" title="Using the starting values from the spec">Default</span>@endunless @unless($s['configured'])<span class="badge text-bg-info">Added {{ $s['business_since'] ? \Carbon\Carbon::createFromFormat('!Y-m', $s['business_since'])->format('M Y') : '' }}</span>@endunless</td>
              <td class="bf-num">{{ Money::lkr($s['monthly_rent_target'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($s['monthly_rent_target'] * 12, false) }}</td>
              <td class="bf-num">{{ Money::lkr($s['insurance_premium'], false) }}</td>
              <td>{{ $monthName($s['insurance_renewal_month']) }}@if($v->tracker_insurance_expires)<div class="small text-muted">Date on record: {{ $v->tracker_insurance_expires->format('d M Y') }}</div>@endif</td>
              <td class="bf-num">{{ Money::lkr($s['insurance_premium'] / 12, false) }}</td>
              <td class="bf-num">{{ Money::lkr($s['licence_annual_cost'], false) }}</td>
              <td>{{ $monthName($s['licence_renewal_month']) }}@if($v->tracker_license_expires)<div class="small text-muted">Date on record: {{ $v->tracker_license_expires->format('d M Y') }}</div>@endif</td>
              <td class="bf-num">{{ Money::lkr($s['licence_annual_cost'] / 12, false) }}</td>
              @if($canEdit)
                <td><button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#settings-{{ $v->id }}">Edit</button>
                  @unless($s['configured'])
                    <form method="post" action="{{ route('business-finance.renewals.vehicles.remove', $v->id) }}" class="d-inline" onsubmit="return confirm('Remove {{ $v->plate_no }} from Business Finance? Its records are kept.')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm">Remove</button></form>
                  @endunless
                </td>
              @endif
            </tr>
            @if($canEdit)
              <tr class="collapse" id="settings-{{ $v->id }}">
                <td colspan="10" class="bg-light">
                  <form method="post" action="{{ route('business-finance.renewals.settings.update', $v->id) }}" class="row g-2 align-items-end">
                    @csrf @method('PUT')
                    <div class="col-6 col-md-2"><label class="form-label small">Monthly rent target</label><input type="number" step="0.01" min="0" name="monthly_rent_target" class="form-control form-control-sm" value="{{ $s['monthly_rent_target'] }}" required></div>
                    <div class="col-6 col-md-2"><label class="form-label small">Insurance premium</label><input type="number" step="0.01" min="0" name="insurance_premium" class="form-control form-control-sm" value="{{ $s['insurance_premium'] }}" required></div>
                    <div class="col-6 col-md-2"><label class="form-label small">Insurance month</label>
                      <select name="insurance_renewal_month" class="form-select form-select-sm">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($s['insurance_renewal_month'] === $m)>{{ $monthName($m) }}</option>@endforeach</select></div>
                    <div class="col-6 col-md-2"><label class="form-label small">Licence (annual)</label><input type="number" step="0.01" min="0" name="licence_annual_cost" class="form-control form-control-sm" value="{{ $s['licence_annual_cost'] }}" required></div>
                    <div class="col-6 col-md-2"><label class="form-label small">Licence month</label>
                      <select name="licence_renewal_month" class="form-select form-select-sm">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($s['licence_renewal_month'] === $m)>{{ $monthName($m) }}</option>@endforeach</select></div>
                    <div class="col-6 col-md-2 d-flex gap-2"><button class="btn btn-dark btn-sm flex-fill">Save</button><button type="button" class="btn btn-outline-secondary btn-sm" onclick="this.form.reset()" data-bs-toggle="collapse" data-bs-target="#settings-{{ $v->id }}">Cancel</button></div>
                  </form>
                </td>
              </tr>
            @endif
          @endforeach
        </tbody>
        <tfoot>
          <tr class="fw-bold">
            <td>Total</td>
            <td class="bf-num">{{ Money::lkr($totals['target'], false) }}</td>
            <td class="bf-num">{{ Money::lkr($totals['target'] * 12, false) }}</td>
            <td class="bf-num">{{ Money::lkr($totals['premium'], false) }}</td>
            <td></td>
            <td class="bf-num">{{ Money::lkr($totals['premium'] / 12, false) }}</td>
            <td class="bf-num">{{ Money::lkr($totals['licence'], false) }}</td>
            <td></td>
            <td class="bf-num">{{ Money::lkr($totals['licence'] / 12, false) }}</td>
            @if($canEdit)<td></td>@endif
          </tr>
        </tfoot>
      </table>
    </div>
    <div class="px-3 py-2 bf-scope border-top">
      Exact renewal dates come from each vehicle's insurance and licence expiry dates on the Vehicles page; update them there after each renewal.
    </div>
  </div>

  @if($canEdit)
    <div class="bf-card mb-3">
      <div class="card-header px-3 py-2">Add a vehicle to Business Finance</div>
      <form method="post" action="{{ route('business-finance.renewals.vehicles.add') }}" class="p-3 row g-2 align-items-end">
        @csrf
        <div class="col-12 bf-scope">For a vehicle bought with finance, use <a href="{{ route('business-finance.growth.index') }}">Mark as purchased</a> on its plan instead. Personal vehicles such as the Aqua cannot be added.</div>
        <div class="col-md-3"><label class="form-label small mb-0">Vehicle</label>
          <select name="vehicle_id" class="form-select form-select-sm" required><option value="">Choose…</option>@foreach($candidates as $c)<option value="{{ $c->id }}">{{ $c->plate_no }} · {{ trim($c->make . ' ' . $c->model) ?: $c->name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-0">In business from</label><input type="date" name="business_since" class="form-control form-control-sm" value="{{ now()->startOfMonth()->toDateString() }}" required></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-0">Monthly rent target</label><input type="number" step="0.01" min="0" name="monthly_rent_target" class="form-control form-control-sm" value="60000" required></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-0">Insurance per year</label><input type="number" step="0.01" min="0" name="insurance_premium" class="form-control form-control-sm" value="0" required></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-0">Ins. month</label><select name="insurance_renewal_month" class="form-select form-select-sm">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($m === now()->month)>{{ \Carbon\Carbon::create(null, $m, 1)->format('M') }}</option>@endforeach</select></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-0">Licence / yr</label><input type="number" step="0.01" min="0" name="licence_annual_cost" class="form-control form-control-sm" value="5000" required></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-0">Lic. month</label><select name="licence_renewal_month" class="form-select form-select-sm">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($m === 9)>{{ \Carbon\Carbon::create(null, $m, 1)->format('M') }}</option>@endforeach</select></div>
        <div class="col-12 col-md-12 col-lg-auto d-grid"><button class="btn btn-dark btn-sm">Add</button></div>
      </form>
    </div>
  @endif

  <div class="row g-3">
    <div class="col-12 col-lg-5">
      <div class="bf-card">
        <div class="card-header px-3 py-2">Upcoming renewals (next 12 months)</div>
        <table class="table table-sm bf-table mb-0">
          <thead><tr><th>Type</th><th>Vehicle</th><th>Due</th><th class="bf-num">Expected</th></tr></thead>
          <tbody>
            @forelse($forecast as $f)
              <tr>
                <td>{{ $f['type'] }}</td>
                <td>{{ $f['vehicle']->plate_no }}</td>
                <td>{{ $f['date_known'] ? $f['due']->format('d M Y') : $f['due']->format('M Y') . ' (date not set)' }}
                  @if($f['date_known'] && $f['due']->isPast())<span class="badge text-bg-danger">Overdue</span>@endif</td>
                <td class="bf-num">{{ Money::lkr($f['amount'], false) }}</td>
              </tr>
            @empty
              <tr><td colspan="4" class="text-muted">Nothing due.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <div class="col-12 col-lg-7">
      <div class="bf-card">
        <div class="card-header px-3 py-2 d-flex justify-content-between"><span>Payment history</span><span class="bf-view-tag bf-view-cash">Cash View</span></div>
        <div class="table-responsive">
          <table class="table table-sm bf-table mb-0">
            <thead><tr><th>Date</th><th>Vehicle</th><th>Type</th><th>Description</th><th class="bf-num">Paid</th></tr></thead>
            <tbody>
              @forelse($history as $e)
                <tr>
                  <td>{{ $e->service_date->format('d M Y') }}</td>
                  <td>{{ $e->vehicle?->plate_no }}</td>
                  <td>{{ ucfirst($e->bf_category) }}</td>
                  <td>{{ $e->part_name }}</td>
                  <td class="bf-num">{{ Money::lkr($e->amount, false) }}</td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-muted">No insurance or licence payments recorded.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        <div class="px-3 py-2 bf-scope border-top">From Vehicle Maintenance records whose description mentions insurance or licence.</div>
      </div>
    </div>
  </div>
</div>
@endsection
