@extends('layouts.app')
@section('title', 'Business Finance · ' . $vehicle->plate_no)

@use('App\Services\BusinessFinance\Money')
@php
  $s = $vehicle->bf_settings;
  $t = $rows['total'];
  $hasFinance = ($t['finance_paid'] ?? 0) > 0;
  $monthName = fn ($m) => \Carbon\Carbon::create(null, $m, 1)->format('F');
@endphp

@section('content')
<div class="bf-page">
  @include('business-finance.partials.header')

  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
      <h5 class="mb-1">{{ $vehicle->plate_no }} <small class="text-muted fw-normal">{{ trim($vehicle->make . ' ' . $vehicle->model) }}</small></h5>
      <div class="bf-scope">
        Monthly rent target {{ Money::lkr($s['monthly_rent_target']) }} ·
        Insurance {{ Money::lkr($s['insurance_premium']) }} renews {{ $monthName($s['insurance_renewal_month']) }}{{ $vehicle->tracker_insurance_expires ? ' (' . $vehicle->tracker_insurance_expires->format('d M Y') . ')' : '' }} ·
        Licence {{ Money::lkr($s['licence_annual_cost']) }} renews {{ $monthName($s['licence_renewal_month']) }}{{ $vehicle->tracker_license_expires ? ' (' . $vehicle->tracker_license_expires->format('d M Y') . ')' : '' }}
      </div>
    </div>
    <form method="get" class="d-flex gap-2 align-items-end">
      <input type="hidden" name="view" value="full">
      <a href="{{ route('business-finance.vehicles.show', $vehicle->id) }}" class="btn btn-outline-primary btn-sm">← Simple view</a>
      <div>
        <label class="form-label small fw-semibold mb-0" for="v-year">Year</label>
        <select id="v-year" name="year" class="form-select form-select-sm">
          @foreach(range(now()->year + 1, now()->year - 4) as $y)
            <option value="{{ $y }}" @selected($period->year === $y)>{{ $y }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="form-label small fw-semibold mb-0" for="v-month">Month</label>
        <select id="v-month" name="month" class="form-select form-select-sm">
          <option value="" @selected(!$period->month)>All Year</option>
          @foreach(range(1, 12) as $m)
            <option value="{{ $m }}" @selected($period->month === $m)>{{ $monthName($m) }}</option>
          @endforeach
        </select>
      </div>
      <button class="btn btn-dark btn-sm">Apply</button>
    </form>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="bf-card p-3 h-100">
      <div class="bf-kpi-label">Rent received <span class="bf-view-tag bf-view-cash">Cash</span></div>
      <div class="bf-kpi-value">{{ Money::lkr($t['cash_in']) }}</div>
      <div class="bf-kpi-note">Target {{ Money::lkr($t['target']) }}</div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="bf-card p-3 h-100">
      <div class="bf-kpi-label">Expenses paid <span class="bf-view-tag bf-view-cash">Cash</span></div>
      <div class="bf-kpi-value">{{ Money::lkr($t['cash_out'] + $t['finance_paid']) }}</div>
      <div class="bf-kpi-note">Cash movement <span class="{{ Money::signClass($t['cash_net']) }}">{{ Money::lkr($t['cash_net']) }}</span></div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="bf-card p-3 h-100">
      <div class="bf-kpi-label">Outstanding rent</div>
      <div class="bf-kpi-value {{ $t['outstanding'] > 0 ? 'bf-neg' : '' }}">{{ Money::lkr($t['outstanding']) }}</div>
      <div class="bf-kpi-note">Due on or before today, unpaid</div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="bf-card p-3 h-100">
      <div class="bf-kpi-label">Net profit / loss <span class="bf-view-tag bf-view-mgmt">Mgmt P&amp;L</span></div>
      <div class="bf-kpi-value {{ Money::signClass($t['mgmt_net']) }}">{{ Money::lkr($t['mgmt_net']) }}</div>
      <div class="bf-kpi-note">After insurance &amp; licence allocation</div>
    </div></div>
  </div>

  <div class="bf-card mb-3">
    <div class="card-header px-3 py-2">Month by month · {{ $period->label() }}</div>
    <div class="table-responsive">
      <table class="table table-sm bf-table mb-0">
        <thead>
          <tr>
            <th>Month</th>
            <th class="bf-num">Target</th>
            <th class="bf-num">Rent received<br><small>Cash</small></th>
            <th class="bf-num">Expenses paid<br><small>Cash</small></th>
            @if($hasFinance)<th class="bf-num">Installments<br><small>Cash</small></th>@endif
            <th class="bf-num">Cash movement</th>
            <th class="bf-num">Rent earned<br><small>Mgmt</small></th>
            <th class="bf-num">Running costs<br><small>Mgmt</small></th>
            <th class="bf-num">Insurance alloc.</th>
            <th class="bf-num">Licence alloc.</th>
            @if($hasFinance)<th class="bf-num">Finance interest</th>@endif
            <th class="bf-num">Management P&amp;L</th>
          </tr>
        </thead>
        <tbody>
          @foreach($rows['months'] as $ym => $r)
            <tr>
              <td>{{ \Carbon\Carbon::createFromFormat('!Y-m', $ym)->format('M Y') }}</td>
              <td class="bf-num">{{ Money::lkr($r['target'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($r['cash_in'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($r['cash_out'], false) }}</td>
              @if($hasFinance)<td class="bf-num">{{ Money::lkr($r['finance_paid'], false) }}</td>@endif
              <td class="bf-num {{ Money::signClass($r['cash_net']) }}">{{ Money::lkr($r['cash_net'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($r['earned'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($r['operating'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($r['insurance_alloc'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($r['licence_alloc'], false) }}</td>
              @if($hasFinance)<td class="bf-num">{{ Money::lkr($r['finance_interest'], false) }}</td>@endif
              <td class="bf-num fw-semibold {{ Money::signClass($r['mgmt_net']) }}">{{ Money::lkr($r['mgmt_net'], false) }}</td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr class="fw-bold">
            <td>Total</td>
            <td class="bf-num">{{ Money::lkr($t['target'], false) }}</td>
            <td class="bf-num">{{ Money::lkr($t['cash_in'], false) }}</td>
            <td class="bf-num">{{ Money::lkr($t['cash_out'], false) }}</td>
            @if($hasFinance)<td class="bf-num">{{ Money::lkr($t['finance_paid'], false) }}</td>@endif
            <td class="bf-num {{ Money::signClass($t['cash_net']) }}">{{ Money::lkr($t['cash_net'], false) }}</td>
            <td class="bf-num">{{ Money::lkr($t['earned'], false) }}</td>
            <td class="bf-num">{{ Money::lkr($t['operating'], false) }}</td>
            <td class="bf-num">{{ Money::lkr($t['insurance_alloc'], false) }}</td>
            <td class="bf-num">{{ Money::lkr($t['licence_alloc'], false) }}</td>
            @if($hasFinance)<td class="bf-num">{{ Money::lkr($t['finance_interest'], false) }}</td>@endif
            <td class="bf-num {{ Money::signClass($t['mgmt_net']) }}">{{ Money::lkr($t['mgmt_net'], false) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
    <div class="px-3 py-2 bf-scope border-top">Targets and allocations are only counted for months that have started.</div>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-12 col-lg-4">
      <div class="bf-card h-100">
        <div class="card-header px-3 py-2">Expenses by category</div>
        <table class="table table-sm bf-table mb-0">
          <tbody>
            @forelse($t['categories'] as $cat => $amount)
              <tr><td>{{ $categories[$cat] ?? $cat }}</td><td class="bf-num">{{ Money::lkr($amount, false) }}</td></tr>
            @empty
              <tr><td class="text-muted">No expenses in this period.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <div class="col-12 col-lg-8">
      <div class="bf-card h-100">
        <div class="card-header px-3 py-2">Repair, service &amp; renewal history</div>
        <div class="table-responsive">
          <table class="table table-sm bf-table mb-0">
            <thead><tr><th>Date</th><th>Category</th><th>Description</th><th class="bf-num">Odometer</th><th class="bf-num">Amount</th></tr></thead>
            <tbody>
              @forelse($pl['expenses'] as $e)
                <tr>
                  <td>{{ $e->service_date->format('d M Y') }}</td>
                  <td>{{ $categories[$e->bf_category] ?? $e->bf_category }}</td>
                  <td>{{ $e->part_name }}@if($e->note)<div class="small text-muted">{{ $e->note }}</div>@endif</td>
                  <td class="bf-num">{{ $e->mileage ? number_format($e->mileage) . ' km' : '—' }}</td>
                  <td class="bf-num">{{ Money::lkr($e->amount, false) }}</td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-muted">No repairs or service recorded in this period.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-12 col-lg-7">
      <div class="bf-card">
        <div class="card-header px-3 py-2">Rental payment history</div>
        <div class="table-responsive">
          <table class="table table-sm bf-table mb-0">
            <thead><tr><th>Month</th><th>Tenant</th><th>Due date</th><th class="bf-num">Due</th><th class="bf-num">Received</th><th>Paid on</th><th>Method</th><th>Status</th></tr></thead>
            <tbody>
              @forelse($pl['payments'] as $p)
                <tr>
                  <td>
                    {{ \Carbon\Carbon::createFromFormat('!Y-m', $p->month)->format('M Y') }}
                    @if($p->bf_paid_for_earlier_month)
                      <div class="small text-muted">received in {{ $p->paid_date->format('M Y') }}</div>
                    @endif
                  </td>
                  <td>{{ $p->rental?->customer?->name ?? '—' }}</td>
                  <td>{{ $p->due_date?->format('d M Y') }}</td>
                  <td class="bf-num">{{ Money::lkr($p->amount, false) }}</td>
                  <td class="bf-num">{{ $p->paid_amount !== null ? Money::lkr($p->paid_amount, false) : '—' }}</td>
                  <td>{{ $p->paid_date?->format('d M Y') ?? '—' }}</td>
                  <td>{{ $p->method ? ucfirst($p->method) : '—' }}</td>
                  <td>@include('business-finance.partials.payment-status', ['status' => $p->bf_status, 'daysLate' => $p->bf_days_late])</td>
                </tr>
              @empty
                <tr><td colspan="8" class="text-muted">No rental payments in this period.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-12 col-lg-5">
      <div class="bf-card">
        <div class="card-header px-3 py-2">Reserve movements for this vehicle</div>
        <table class="table table-sm bf-table mb-0">
          <thead><tr><th>Date</th><th>Fund</th><th>Type</th><th class="bf-num">Amount</th></tr></thead>
          <tbody>
            @forelse($reserveMovements as $m)
              <tr>
                <td>{{ $m->date->format('d M Y') }}</td>
                <td>{{ $m->fund?->name }}</td>
                <td>{{ \App\Models\BusinessFinance\ReserveMovement::TYPES[$m->type] ?? $m->type }}</td>
                <td class="bf-num">{{ Money::lkr($m->signedAmount(), false) }}</td>
              </tr>
            @empty
              <tr><td colspan="4" class="text-muted">None in this period.</td></tr>
            @endforelse
          </tbody>
        </table>
        <div class="px-3 py-2 bf-scope border-top">Reserve movements are set-aside cash, not expenses.</div>
      </div>
    </div>
  </div>
</div>
@endsection
