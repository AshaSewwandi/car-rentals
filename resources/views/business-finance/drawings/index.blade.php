@extends('layouts.app')
@section('title', 'Business Finance · Owner Withdrawals')

@use('App\Services\BusinessFinance\Money')
@php
  $canEdit = auth()->user()->isSuperAdmin();
  $total = (float) $drawings->sum('amount');
  $putBack = (float) $repayments->sum('amount');
  $kept = $cashGain - $total + $putBack;
@endphp

@section('content')
<div class="bf-page">
  @include('business-finance.partials.header')

  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
      <h5 class="mb-1">Owner withdrawals</h5>
      <div class="bf-scope">Money taken from the business for personal use. It reduces business cash but is <strong>not</strong> a business expense, so profit is not affected.</div>
    </div>
    <form method="get" class="d-flex gap-2 align-items-end">
      <input type="hidden" name="view" value="full">
      <a href="{{ route('business-finance.drawings.index') }}" class="btn btn-outline-primary btn-sm">← Simple view</a>
      <div>
        <label class="form-label small fw-semibold mb-0" for="d-year">Year</label>
        <select id="d-year" name="year" class="form-select form-select-sm">
          @foreach(range(now()->year + 1, now()->year - 4) as $y)
            <option value="{{ $y }}" @selected($period->year === $y)>{{ $y }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="form-label small fw-semibold mb-0" for="d-month">Month</label>
        <select id="d-month" name="month" class="form-select form-select-sm">
          <option value="" @selected(!$period->month)>All Year</option>
          @foreach(range(1, 12) as $m)
            <option value="{{ $m }}" @selected($period->month === $m)>{{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}</option>
          @endforeach
        </select>
      </div>
      <button class="btn btn-dark btn-sm">Apply</button>
    </form>
  </div>

  <div class="bf-card p-3 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <span class="bf-view-tag bf-view-cash">Cash View</span>
      <span class="bf-scope">{{ $period->label() }}</span>
    </div>
    <div class="bf-eq">
      <div class="bf-eq-tile">
        <div class="bf-kpi-label">Cash gain from the vehicles</div>
        <div class="bf-kpi-value {{ Money::signClass($cashGain) }}"><small>LKR</small> {{ Money::whole($cashGain) }}</div>
      </div>
      <div class="bf-eq-op" aria-hidden="true">−</div>
      <div class="bf-eq-tile">
        <div class="bf-kpi-label">Taken for personal use</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($total) }}</div>
        <div class="bf-kpi-note">{{ $drawings->count() }} withdrawal(s)@if($putBack > 0) · LKR {{ Money::whole($putBack) }} put back, so net LKR {{ Money::whole($total - $putBack) }}@endif</div>
      </div>
      <div class="bf-eq-op" aria-hidden="true">=</div>
      <div class="bf-eq-tile bf-eq-result">
        <div class="bf-kpi-label">Cash kept in the business</div>
        <div class="bf-kpi-value {{ Money::signClass($kept) }}"><small>LKR</small> {{ Money::whole($kept) }}</div>
      </div>
    </div>
  </div>

  @if($canEdit)
    <div class="bf-card mb-3">
      <div class="card-header px-3 py-2">Record a withdrawal</div>
      <form method="post" action="{{ route('business-finance.drawings.store') }}" class="p-3 row g-2 align-items-end">
        @csrf
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="w-date">Date</label>
          <input id="w-date" type="date" name="date" class="form-control form-control-sm" value="{{ old('date', now()->toDateString()) }}" required>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="w-amount">Amount (LKR)</label>
          <input id="w-amount" type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" value="{{ old('amount') }}" required>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="w-source">Taken from</label>
          <select id="w-source" name="source" class="form-select form-select-sm" onchange="document.getElementById('w-fund-wrap').classList.toggle('d-none', this.value !== 'reserve')">
            <option value="cash" @selected(old('source', 'cash') === 'cash')>Business cash</option>
            <option value="reserve" @selected(old('source') === 'reserve')>A reserve fund</option>
          </select>
        </div>
        <div class="col-6 col-md-2 {{ old('source') === 'reserve' ? '' : 'd-none' }}" id="w-fund-wrap">
          <label class="form-label small fw-semibold" for="w-fund">Reserve fund</label>
          <select id="w-fund" name="reserve_fund_id" class="form-select form-select-sm">
            @foreach($funds as $fund)
              <option value="{{ $fund->id }}" @selected((int) old('reserve_fund_id') === $fund->id)>{{ $fund->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label small fw-semibold" for="w-purpose">What it was for</label>
          <input id="w-purpose" type="text" name="purpose" maxlength="150" class="form-control form-control-sm" value="{{ old('purpose') }}" placeholder="e.g. Household, school fees" required>
        </div>
        <div class="col-12 col-md-1 d-grid"><button class="btn btn-dark btn-sm">Record</button></div>
      </form>
    </div>
  @endif

  <div class="bf-card">
    <div class="card-header px-3 py-2">Withdrawals · {{ $period->label() }}</div>
    <div class="table-responsive">
      <table class="table table-sm bf-table bf-nowrap mb-0">
        <thead><tr><th>Date</th><th>Purpose</th><th>Taken from</th><th class="bf-num">Amount</th>@if($canEdit)<th></th>@endif</tr></thead>
        <tbody>
          @forelse($drawings as $d)
            <tr>
              <td>{{ $d->date->format('d M Y') }}</td>
              <td class="bf-wrap">{{ $d->purpose }}</td>
              <td>{{ $d->source === 'reserve' ? ($d->fund?->name ?? 'Reserve fund') : 'Business cash' }}</td>
              <td class="bf-num">{{ Money::lkr($d->amount, false) }}</td>
              @if($canEdit)
                <td class="text-end">
                  <form method="post" action="{{ route('business-finance.drawings.destroy', $d) }}" onsubmit="return confirm('Delete this withdrawal?')">
                    @csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm">Delete</button>
                  </form>
                </td>
              @endif
            </tr>
          @empty
            <tr><td colspan="5" class="text-muted">No withdrawals in this period.</td></tr>
          @endforelse
        </tbody>
        @if($drawings->isNotEmpty())
          <tfoot><tr class="fw-bold"><td colspan="3">Total</td><td class="bf-num">{{ Money::lkr($total, false) }}</td>@if($canEdit)<td></td>@endif</tr></tfoot>
        @endif
      </table>
    </div>
  </div>
  @if($repayments->isNotEmpty())
    <div class="bf-card mt-3">
      <div class="card-header px-3 py-2">Money put back · {{ $period->label() }}</div>
      <div class="table-responsive">
        <table class="table table-sm bf-table bf-nowrap mb-0">
          <thead><tr><th>Date</th><th>For withdrawal</th><th>Put into</th><th class="bf-num">Amount</th></tr></thead>
          <tbody>
            @foreach($repayments as $r)
              <tr>
                <td>{{ $r->date->format('d M Y') }}</td>
                <td class="bf-wrap">{{ $r->drawing ? $r->drawing->purpose . ' (' . $r->drawing->date->format('d M Y') . ')' : '—' }}</td>
                <td>{{ $r->destination === 'reserve' ? ($r->fund?->name ?? 'Reserve fund') : 'Business cash' }}</td>
                <td class="bf-num bf-pos">{{ Money::lkr($r->amount, false) }}</td>
              </tr>
            @endforeach
          </tbody>
          <tfoot><tr class="fw-bold"><td colspan="3">Total put back</td><td class="bf-num">{{ Money::lkr($putBack, false) }}</td></tr></tfoot>
        </table>
      </div>
    </div>
  @endif
</div>
@endsection
