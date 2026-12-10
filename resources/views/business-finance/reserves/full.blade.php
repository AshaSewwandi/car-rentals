@extends('layouts.app')
@section('title', 'Business Finance · Reserves')

@use('App\Services\BusinessFinance\Money')
@use('App\Models\BusinessFinance\ReserveMovement')
@php
  $allVehicles = $vehicles;
  $canEdit = auth()->user()->isSuperAdmin();
@endphp

@section('content')
<div class="bf-page">
  @include('business-finance.partials.header')

  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
      <h5 class="mb-1">Business reserves</h5>
      <div class="bf-scope">Closing balance = opening balance + contributions + transfers in − withdrawals − transfers out. Reserve movements are not expenses.</div>
    </div>
    <form method="get" class="d-flex gap-2 align-items-end">
      <input type="hidden" name="view" value="full">
      <a href="{{ route('business-finance.reserves.index') }}" class="btn btn-outline-primary btn-sm">← Simple view</a>
      <div>
        <label class="form-label small fw-semibold mb-0" for="r-year">Year</label>
        <select id="r-year" name="year" class="form-select form-select-sm">
          @foreach(range(now()->year + 1, now()->year - 4) as $y)
            <option value="{{ $y }}" @selected($period->year === $y)>{{ $y }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="form-label small fw-semibold mb-0" for="r-month">Month</label>
        <select id="r-month" name="month" class="form-select form-select-sm">
          <option value="" @selected(!$period->month)>All Year</option>
          @foreach(range(1, 12) as $m)
            <option value="{{ $m }}" @selected($period->month === $m)>{{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}</option>
          @endforeach
        </select>
      </div>
      <button class="btn btn-dark btn-sm">Apply</button>
    </form>
  </div>

  <div class="bf-card mb-3">
    <div class="card-header px-3 py-2">Fund balances · {{ $period->label() }}</div>
    <div class="table-responsive">
      <table class="table bf-table mb-0">
        <thead>
          <tr>
            <th>Fund</th><th class="bf-num">Opening</th><th class="bf-num">Contributions</th><th class="bf-num">Withdrawals</th>
            <th class="bf-num">Transfers in</th><th class="bf-num">Transfers out</th><th class="bf-num">Closing</th>
            <th class="bf-num">Balance today</th><th class="bf-num">Monthly target</th><th class="bf-num">Low-balance alert</th>
            @if($canEdit)<th></th>@endif
          </tr>
        </thead>
        <tbody>
          @foreach($summary as $line)
            @php $fund = $line['fund']; @endphp
            <tr>
              <td class="fw-semibold">{{ $fund->name }} @if($line['low'])<span class="badge text-bg-warning">Low</span>@endif</td>
              <td class="bf-num">{{ Money::lkr($line['opening'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($line['contributions'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($line['withdrawals'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($line['transfers_in'], false) }}</td>
              <td class="bf-num">{{ Money::lkr($line['transfers_out'], false) }}</td>
              <td class="bf-num fw-bold {{ $line['closing'] < 0 ? 'bf-neg' : '' }}">{{ Money::lkr($line['closing'], false) }}</td>
              <td class="bf-num {{ $line['current'] < 0 ? 'bf-neg' : '' }}">{{ Money::lkr($line['current'], false) }}</td>
              <td class="bf-num">{{ $fund->monthly_target !== null ? Money::lkr($fund->monthly_target, false) : 'Not set' }}</td>
              <td class="bf-num">{{ $fund->low_balance_threshold !== null ? Money::lkr($fund->low_balance_threshold, false) : 'Not set' }}</td>
              @if($canEdit)
                <td><button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#fund-{{ $fund->id }}">Edit</button></td>
              @endif
            </tr>
            @if($canEdit)
              <tr class="collapse" id="fund-{{ $fund->id }}">
                <td colspan="11" class="bg-light">
                  <form method="post" action="{{ route('business-finance.reserves.funds.update', $fund) }}" class="row g-2 align-items-end">
                    @csrf @method('PUT')
                    <div class="col-6 col-md-3"><label class="form-label small">Opening balance (LKR)</label><input type="number" step="0.01" min="0" name="opening_balance" class="form-control form-control-sm" value="{{ $fund->opening_balance }}" required></div>
                    <div class="col-6 col-md-2"><label class="form-label small">Opening date</label><input type="date" name="opening_date" class="form-control form-control-sm" value="{{ $fund->opening_date?->toDateString() }}"></div>
                    <div class="col-6 col-md-3"><label class="form-label small">Monthly contribution target</label><input type="number" step="0.01" min="0" name="monthly_target" class="form-control form-control-sm" value="{{ $fund->monthly_target }}"></div>
                    <div class="col-6 col-md-2"><label class="form-label small">Low-balance alert below</label><input type="number" step="0.01" min="0" name="low_balance_threshold" class="form-control form-control-sm" value="{{ $fund->low_balance_threshold }}"></div>
                    <div class="col-12 col-md-2 d-flex gap-2"><button class="btn btn-dark btn-sm flex-fill">Save</button><button type="button" class="btn btn-outline-secondary btn-sm" onclick="this.form.reset()" data-bs-toggle="collapse" data-bs-target="#fund-{{ $fund->id }}">Cancel</button></div>
                  </form>
                </td>
              </tr>
            @endif
          @endforeach
        </tbody>
        <tfoot>
          <tr class="fw-bold">
            <td>All funds</td>
            <td class="bf-num">{{ Money::lkr($summary->sum('opening'), false) }}</td>
            <td class="bf-num">{{ Money::lkr($summary->sum('contributions'), false) }}</td>
            <td class="bf-num">{{ Money::lkr($summary->sum('withdrawals'), false) }}</td>
            <td class="bf-num">{{ Money::lkr($summary->sum('transfers_in'), false) }}</td>
            <td class="bf-num">{{ Money::lkr($summary->sum('transfers_out'), false) }}</td>
            <td class="bf-num">{{ Money::lkr($summary->sum('closing'), false) }}</td>
            <td class="bf-num">{{ Money::lkr($summary->sum('current'), false) }}</td>
            <td colspan="{{ $canEdit ? 3 : 2 }}"></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>

  @if($canEdit)
    <div class="bf-card mb-3">
      <div class="card-header px-3 py-2">Record a reserve movement</div>
      <form method="post" action="{{ route('business-finance.reserves.movements.store') }}" class="p-3 row g-2 align-items-end">
        @csrf
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="m-type">Type</label>
          <select id="m-type" name="type" class="form-select form-select-sm" required>
            <option value="contribution" @selected(old('type') === 'contribution')>Contribution</option>
            <option value="withdrawal" @selected(old('type') === 'withdrawal')>Withdrawal / payment</option>
            <option value="transfer" @selected(old('type') === 'transfer')>Transfer between funds</option>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="m-fund">Fund (from)</label>
          <select id="m-fund" name="reserve_fund_id" class="form-select form-select-sm" required>
            @foreach($summary as $line)
              <option value="{{ $line['fund']->id }}" @selected((int) old('reserve_fund_id') === $line['fund']->id)>{{ $line['fund']->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="m-to">To fund (transfers)</label>
          <select id="m-to" name="to_fund_id" class="form-select form-select-sm">
            <option value="">—</option>
            @foreach($summary as $line)
              <option value="{{ $line['fund']->id }}" @selected((int) old('to_fund_id') === $line['fund']->id)>{{ $line['fund']->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="m-date">Date</label>
          <input id="m-date" type="date" name="date" class="form-control form-control-sm" value="{{ old('date', now()->toDateString()) }}" required>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="m-amount">Amount (LKR)</label>
          <input id="m-amount" type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" value="{{ old('amount') }}" required>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold" for="m-vehicle">Vehicle (optional)</label>
          <select id="m-vehicle" name="vehicle_id" class="form-select form-select-sm">
            <option value="">—</option>
            @foreach($vehicles as $v)
              <option value="{{ $v->id }}" @selected((int) old('vehicle_id') === $v->id)>{{ $v->plate_no }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-5">
          <label class="form-label small fw-semibold" for="m-link">Linked payment (withdrawals only, optional)</label>
          <select id="m-link" name="vehicle_maintenance_id" class="form-select form-select-sm">
            <option value="">—</option>
            @foreach($linkablePayments as $e)
              <option value="{{ $e->id }}" @selected((int) old('vehicle_maintenance_id') === $e->id)>
                {{ $e->service_date->format('d M Y') }} · {{ $vehicles->firstWhere('id', $e->vehicle_id)?->plate_no }} · {{ $e->part_name }} · {{ Money::lkr($e->amount) }}
              </option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-5">
          <label class="form-label small fw-semibold" for="m-note">Note</label>
          <input id="m-note" type="text" name="note" maxlength="255" class="form-control form-control-sm" value="{{ old('note') }}">
        </div>
        <div class="col-12 col-md-2 d-grid"><button class="btn btn-dark btn-sm">Record</button></div>
      </form>
    </div>
  @endif

  <div class="bf-card">
    <div class="card-header px-3 py-2">Movements · {{ $period->label() }}</div>
    <div class="table-responsive">
      <table class="table table-sm bf-table mb-0">
        <thead><tr><th>Date</th><th>Fund</th><th>Type</th><th>Vehicle</th><th>Linked payment</th><th>Note</th><th class="bf-num">Amount</th>@if($canEdit)<th></th>@endif</tr></thead>
        <tbody>
          @forelse($movements as $m)
            <tr>
              <td>{{ $m->date->format('d M Y') }}</td>
              <td>{{ $m->fund?->name }}</td>
              <td>{{ ReserveMovement::TYPES[$m->type] ?? $m->type }}</td>
              <td>{{ $m->vehicle?->plate_no ?? '—' }}</td>
              <td>{{ $m->maintenance ? $m->maintenance->part_name . ' (' . $m->maintenance->service_date->format('d M Y') . ')' : '—' }}</td>
              <td>{{ $m->note }}</td>
              <td class="bf-num {{ Money::signClass($m->signedAmount()) }}">{{ Money::lkr($m->signedAmount(), false) }}</td>
              @if($canEdit)
                <td>
                  <form method="post" action="{{ route('business-finance.reserves.movements.destroy', $m) }}" onsubmit="return confirm('{{ $m->transfer_group ? 'Delete both sides of this transfer?' : 'Delete this movement?' }}')">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-danger btn-sm">Delete</button>
                  </form>
                </td>
              @endif
            </tr>
          @empty
            <tr><td colspan="8" class="text-muted">No reserve movements in this period.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>
@endsection
