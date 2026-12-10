@extends('layouts.app')
@section('title', 'Business Finance · Profit Analysis & New Vehicles')

@use('App\Services\BusinessFinance\Money')
@php
  $canEdit = auth()->user()->isSuperAdmin();
  $monthName = fn ($m) => \Carbon\Carbon::create(null, $m, 1)->format('F');
  $ymLabel = fn ($ym) => $ym ? \Carbon\Carbon::createFromFormat('!Y-m', $ym)->format('M Y') : '—';
  $rows = $analysis['rows'];
  $statusBadge = ['planning' => ['primary', 'Planning'], 'purchased' => ['success', 'Purchased'], 'cancelled' => ['secondary', 'Cancelled']];
@endphp

@section('content')
<div class="bf-page">
  @include('business-finance.partials.header')

  {{-- 1. Profit analysis --}}
  <div class="mb-2"><a href="{{ route('business-finance.growth.index') }}" class="btn btn-outline-primary btn-sm">← Simple view</a></div>
  <h5 class="mb-1">How each vehicle is doing</h5>
  <div class="bf-scope mb-2">
    Monthly averages for {{ $analysis['period']->label() }} (last 12 full months), counting only the months each vehicle was in the business.
    @if($analysis['history'])<span class="badge text-bg-secondary">History before the fresh start · for reference only</span>@elseif($analysis['fresh_start'])<span class="badge text-bg-primary">Since the fresh start on {{ $analysis['fresh_start']->format('d M Y') }}</span>@endif
    <span class="bf-view-tag bf-view-mgmt">Management P&amp;L</span>
  </div>

  <div class="bf-card mb-3">
    <div class="table-responsive">
      <table class="table bf-table bf-nowrap mb-0">
        <thead>
          <tr>
            <th>Vehicle</th>
            <th class="bf-num">Rent earned / month</th>
            <th class="bf-num">Rent collected</th>
            <th class="bf-num">Repairs &amp; service / month</th>
            <th class="bf-num">Ins. &amp; licence / month</th>
            <th class="bf-num">Finance interest / month</th>
            <th class="bf-num">Profit / month</th>
            <th class="bf-num">Profit margin</th>
            <th class="bf-num">Loss months</th>
            <th>Best month</th>
            <th>Worst month</th>
          </tr>
        </thead>
        <tbody>
          @foreach($rows as $r)
            <tr>
              <td class="fw-semibold"><a href="{{ route('business-finance.vehicles.show', $r['vehicle']->id) }}">{{ $r['vehicle']->plate_no }}</a></td>
              <td class="bf-num">{{ Money::whole($r['rent']) }}</td>
              <td class="bf-num">{{ $r['collection_rate'] !== null ? round($r['collection_rate']) . '% of target' : '—' }}</td>
              <td class="bf-num">{{ Money::whole($r['running']) }}</td>
              <td class="bf-num">{{ Money::whole($r['allocations']) }}</td>
              <td class="bf-num">{{ Money::whole($r['finance_interest']) }}</td>
              <td class="bf-num fw-bold {{ Money::signClass($r['profit']) }}">{{ Money::whole($r['profit']) }}</td>
              <td class="bf-num {{ Money::signClass($r['margin'] ?? 0) }}">{{ $r['margin'] !== null ? round($r['margin']) . '%' : '—' }}</td>
              <td class="bf-num">{{ $r['loss_months'] }} of {{ $r['months'] }}</td>
              <td>{{ $ymLabel($r['best_month']) }}</td>
              <td>{{ $ymLabel($r['worst_month']) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div class="px-3 py-2 bf-scope border-top">
      "Rent collected" compares rent received for each month with the LKR target. Low collection is the biggest drag on profit; repairs come next.
    </div>
  </div>

  <div class="bf-eq mb-3">
    <div class="bf-eq-tile">
      <div class="bf-kpi-label">Cash gain per month <span class="bf-view-tag bf-view-cash">Cash</span></div>
      <div class="bf-kpi-value {{ Money::signClass($analysis['avg_monthly_cash_gain']) }}"><small>LKR</small> {{ Money::whole($analysis['avg_monthly_cash_gain']) }}</div>
      <div class="bf-kpi-note">Rent received − all expenses − installments</div>
    </div>
    <div class="bf-eq-op" aria-hidden="true">−</div>
    <div class="bf-eq-tile">
      <div class="bf-kpi-label">Owner withdrawals per month</div>
      <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($analysis['avg_monthly_drawings']) }}</div>
      <div class="bf-kpi-note">Money taken for personal use</div>
    </div>
    <div class="bf-eq-op" aria-hidden="true">=</div>
    <div class="bf-eq-tile bf-eq-result">
      <div class="bf-kpi-label">Cash kept in the business per month</div>
      <div class="bf-kpi-value {{ Money::signClass($analysis['avg_monthly_cash_kept']) }}"><small>LKR</small> {{ Money::whole($analysis['avg_monthly_cash_kept']) }}</div>
      <div class="bf-kpi-note">What is really available to save for a new vehicle</div>
      @if($analysis['fresh_start'])<div class="bf-kpi-note">{{ $analysis['saving_months'] > 0 ? 'Average of ' . $analysis['saving_months'] . ' full month(s) since the fresh start.' : 'No full month since the fresh start yet. Set a monthly saving target on the growth fund to plan now.' }}</div>@endif
    </div>
  </div>

  {{-- 2. Growth fund --}}
  <div class="bf-card p-3 mb-3">
    <div class="row g-3 align-items-center">
      <div class="col-md-4">
        <div class="bf-kpi-label">Down payment savings (Business growth fund)</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($growth['balance'] ?? 0) }}</div>
      </div>
      <div class="col-md-4">
        <div class="bf-kpi-label">Saving per month</div>
        <div class="bf-kpi-value">
          @if(($growth['fund']->monthly_target ?? null) !== null)
            <small>LKR</small> {{ Money::whole($growth['fund']->monthly_target) }}
          @else
            <span class="fs-6 text-muted">No target set</span>
          @endif
        </div>
      </div>
      <div class="col-md-4 bf-scope">
        Add savings as a <strong>contribution</strong> to the Business growth fund on the
        <a href="{{ route('business-finance.reserves.index') }}">Savings Funds</a> page.
        Set a monthly target there too; without one, plans assume you save the cash the business keeps each month.
      </div>
    </div>
  </div>

  {{-- 3. Plans --}}
  <div class="d-flex justify-content-between align-items-end mb-2">
    <h5 class="mb-0">New vehicle plans</h5>
    @if($canEdit)
      <button class="btn btn-dark btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#new-plan">+ New plan</button>
    @endif
  </div>

  @if($canEdit)
    <div class="collapse {{ $errors->any() && old('_form') === 'new-plan' ? 'show' : '' }} mb-3" id="new-plan">
      <div class="bf-card p-3">
        <form method="post" action="{{ route('business-finance.growth.plans.store') }}">
          @csrf
          <input type="hidden" name="_form" value="new-plan">
          @include('business-finance.growth.plan-fields', ['plan' => null])
          <div class="d-flex gap-2 mt-2"><button class="btn btn-dark btn-sm">Save plan</button><button type="button" class="btn btn-outline-secondary btn-sm" onclick="this.form.reset()" data-bs-toggle="collapse" data-bs-target="#new-plan">Cancel</button></div>
        </form>
      </div>
    </div>
  @endif

  @forelse($plans as $plan)
    @php
      $e = $evaluations[$plan->id];
      [$badgeClass, $badgeLabel] = $statusBadge[$plan->status];
      $left = $e['monthly_left_with_finance'];
    @endphp
    <div class="bf-card mb-3">
      <div class="card-header px-3 py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>
          {{ $plan->name }}
          <span class="badge text-bg-{{ $badgeClass }}">{{ $badgeLabel }}</span>
          @if($plan->vehicle)<span class="bf-scope fw-normal">· {{ $plan->vehicle->plate_no }}</span>@endif
        </span>
        @if($canEdit)
          <span class="d-flex gap-2">
            <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#edit-plan-{{ $plan->id }}">Edit</button>
            @if($plan->status === 'planning')
              <button class="btn btn-success btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#buy-plan-{{ $plan->id }}">Mark as purchased</button>
            @endif
            @if($plan->status !== 'purchased')
              <form method="post" action="{{ route('business-finance.growth.plans.destroy', $plan) }}" onsubmit="return confirm('Delete this plan?')">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger btn-sm">Delete</button>
              </form>
            @endif
          </span>
        @endif
      </div>

      <div class="p-3">
        <div class="row g-3">
          {{-- Cost --}}
          <div class="col-12 col-lg-4">
            <h6 class="mb-2">What it costs</h6>
            <table class="table table-sm bf-table mb-0">
              <tr><td>Vehicle price</td><td class="bf-num">{{ Money::whole($plan->vehicle_price) }}</td></tr>
              <tr><td>Down payment</td><td class="bf-num">{{ Money::whole($plan->down_payment) }}</td></tr>
              <tr><td>Borrowed (finance)</td><td class="bf-num">{{ Money::whole($e['financed']) }}</td></tr>
              <tr><td>Installments</td><td class="bf-num">{{ Money::whole($plan->monthly_installment) }} × {{ $plan->installment_months }}</td></tr>
              <tr><td>Total repaid to finance</td><td class="bf-num">{{ Money::whole($e['total_repayable']) }}</td></tr>
              <tr><td>Finance charge (interest)</td><td class="bf-num bf-neg">{{ Money::whole($e['total_interest']) }}</td></tr>
              <tr class="fw-bold"><td>Total you pay</td><td class="bf-num">{{ Money::whole($e['total_cost']) }}</td></tr>
            </table>
          </div>

          {{-- Monthly picture --}}
          <div class="col-12 col-lg-4">
            <h6 class="mb-2">Will the rent pay for it?</h6>
            <table class="table table-sm bf-table mb-2">
              <tr><td>Expected rent</td><td class="bf-num">{{ Money::whole($plan->expected_monthly_rent) }}</td></tr>
              <tr><td>− Installment</td><td class="bf-num">{{ Money::whole($plan->monthly_installment) }}</td></tr>
              <tr><td>− Repairs &amp; service <span class="bf-scope">({{ $e['running_from_history'] ? 'your average' : 'your estimate' }})</span></td><td class="bf-num">{{ Money::whole($e['running']) }}</td></tr>
              <tr><td>− Insurance (1/12)</td><td class="bf-num">{{ Money::whole($e['insurance_month']) }}</td></tr>
              <tr><td>− Licence (1/12)</td><td class="bf-num">{{ Money::whole($e['licence_month']) }}</td></tr>
              <tr class="fw-bold"><td>Left each month</td><td class="bf-num {{ Money::signClass($left) }}">{{ Money::whole($left) }}</td></tr>
            </table>
            @if($left >= 0)
              <div class="alert alert-success py-2 small mb-2">The rent covers the installment and running costs, leaving about <strong>LKR {{ Money::whole($left) }}</strong> a month.</div>
            @else
              <div class="alert alert-danger py-2 small mb-2">The rent is <strong>LKR {{ Money::whole(abs($left)) }}</strong> short each month. You need rent of at least <strong>LKR {{ Money::whole($e['break_even_rent']) }}</strong>, a bigger down payment, or a longer term.</div>
            @endif
            <div class="bf-scope">
              Break-even rent: LKR {{ Money::whole($e['break_even_rent']) }}.
              After the finance is paid off: about LKR {{ Money::whole($e['monthly_left_after_finance']) }} a month.
              Profit per month (Management P&amp;L, only the interest part of the installment is a cost): LKR {{ Money::whole($e['profit_per_month']) }}.
            </div>
          </div>

          {{-- Saving / repayment --}}
          <div class="col-12 col-lg-4">
            @if($plan->status === 'purchased')
              <h6 class="mb-2">Paying off the finance</h6>
              @php $paidPct = $plan->installment_months > 0 ? round($e['paid_count'] / $plan->installment_months * 100) : 0; @endphp
              <div class="d-flex justify-content-between small"><span>{{ $e['paid_count'] }} of {{ $plan->installment_months }} installments paid</span><span>{{ $paidPct }}%</span></div>
              <div class="progress mb-2" style="height: 8px"><div class="progress-bar bg-success" style="width: {{ $paidPct }}%"></div></div>
              <table class="table table-sm bf-table mb-2">
                <tr><td>Paid so far</td><td class="bf-num">{{ Money::whole($e['paid_total']) }}</td></tr>
                <tr><td>Still to pay</td><td class="bf-num">{{ Money::whole($e['balance_left']) }}</td></tr>
                <tr><td>Finance started</td><td class="bf-num">{{ $plan->finance_start_date?->format('M Y') }}</td></tr>
                <tr><td>Last installment due</td><td class="bf-num">{{ $e['finance_end']?->format('M Y') }}</td></tr>
              </table>
              @if($canEdit)
                <form method="post" action="{{ route('business-finance.growth.installments.store', $plan) }}" class="row g-2 align-items-end">
                  @csrf
                  <div class="col-5"><label class="form-label small mb-0">Paid on</label><input type="date" name="date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required></div>
                  <div class="col-4"><label class="form-label small mb-0">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" value="{{ $plan->monthly_installment }}" required></div>
                  <div class="col-3 d-grid"><button class="btn btn-dark btn-sm">Record</button></div>
                </form>
              @endif
            @elseif($plan->status === 'planning')
              <h6 class="mb-2">Saving the down payment</h6>
              <div class="d-flex justify-content-between small"><span>LKR {{ Money::whole($e['saved']) }} of {{ Money::whole($plan->down_payment) }}</span><span>{{ round($e['saved_pct']) }}%</span></div>
              <div class="progress mb-2" style="height: 8px"><div class="progress-bar" style="width: {{ $e['saved_pct'] }}%; background: var(--series-1)"></div></div>
              <table class="table table-sm bf-table mb-2">
                <tr><td>Still to save</td><td class="bf-num">{{ Money::whole($e['remaining_to_save']) }}</td></tr>
                <tr><td>Saving per month</td><td class="bf-num">{{ Money::whole($e['saving_rate']) }}</td></tr>
                <tr class="fw-bold"><td>Ready to buy</td><td class="bf-num">
                  @if($e['remaining_to_save'] <= 0) Now
                  @elseif($e['ready_date']) {{ $e['ready_date']->format('M Y') }} ({{ $e['months_to_save'] }} months)
                  @else —
                  @endif
                </td></tr>
              </table>
              @if($e['remaining_to_save'] > 0 && !$e['ready_date'])
                <div class="alert alert-warning py-2 small mb-0">At the current pace the business is not keeping any cash, so the down payment cannot be saved. Set a monthly saving target on the growth fund, reduce owner withdrawals, or improve rent collection.</div>
              @else
                <div class="bf-scope">Based on the {{ $e['saving_rate_source'] }}. The growth fund is shared by all plans.</div>
              @endif
            @else
              <div class="text-muted">This plan is cancelled.</div>
            @endif
          </div>
        </div>

        @if($plan->notes)<div class="bf-scope mt-2">Notes: {{ $plan->notes }}</div>@endif

        @if($plan->status === 'purchased' && $plan->payments->isNotEmpty())
          <details class="mt-3">
            <summary class="small fw-semibold">Installment history ({{ $plan->payments->count() }})</summary>
            <table class="table table-sm bf-table mt-2 mb-0">
              <thead><tr><th>Paid on</th><th class="bf-num">Amount</th>@if($canEdit)<th></th>@endif</tr></thead>
              <tbody>
                @foreach($plan->payments as $p)
                  <tr>
                    <td>{{ $p->date->format('d M Y') }}</td>
                    <td class="bf-num">{{ Money::lkr($p->amount, false) }}</td>
                    @if($canEdit)
                      <td class="text-end">
                        <form method="post" action="{{ route('business-finance.growth.installments.destroy', $p) }}" onsubmit="return confirm('Delete this installment?')">
                          @csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0">Delete</button>
                        </form>
                      </td>
                    @endif
                  </tr>
                @endforeach
              </tbody>
            </table>
          </details>
        @endif
      </div>

      @if($canEdit)
        <div class="collapse border-top" id="edit-plan-{{ $plan->id }}">
          <form method="post" action="{{ route('business-finance.growth.plans.update', $plan) }}" class="p-3 bg-light">
            @csrf @method('PUT')
            @include('business-finance.growth.plan-fields', ['plan' => $plan])
            @if($plan->status !== 'purchased')
              <div class="mt-2" style="max-width: 220px">
                <label class="form-label small mb-0">Status</label>
                <select name="status" class="form-select form-select-sm">
                  <option value="planning" @selected($plan->status === 'planning')>Planning</option>
                  <option value="cancelled" @selected($plan->status === 'cancelled')>Cancelled</option>
                </select>
              </div>
            @endif
            <div class="d-flex gap-2 mt-2"><button class="btn btn-dark btn-sm">Save changes</button><button type="button" class="btn btn-outline-secondary btn-sm" onclick="this.form.reset()" data-bs-toggle="collapse" data-bs-target="#edit-plan-{{ $plan->id }}">Cancel</button></div>
          </form>
        </div>

        @if($plan->status === 'planning')
          <div class="collapse border-top" id="buy-plan-{{ $plan->id }}">
            <form method="post" action="{{ route('business-finance.growth.plans.purchase', $plan) }}" class="p-3 bg-light row g-2 align-items-end">
              @csrf
              <div class="col-12 bf-scope">
                First add the new vehicle on the <a href="{{ route('vehicles.index') }}">Vehicles</a> page, then choose it here. It joins Business Finance with this plan's rent target, insurance and licence.
              </div>
              <div class="col-md-3">
                <label class="form-label small mb-0">Vehicle</label>
                <select name="vehicle_id" class="form-select form-select-sm" required>
                  <option value="">Choose…</option>
                  @foreach($candidates as $c)
                    <option value="{{ $c->id }}">{{ $c->plate_no }} · {{ trim($c->make . ' ' . $c->model) ?: $c->name }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-6 col-md-2"><label class="form-label small mb-0">Bought on</label><input type="date" name="purchase_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required></div>
              <div class="col-6 col-md-2"><label class="form-label small mb-0">First installment</label><input type="date" name="finance_start_date" class="form-control form-control-sm" value="{{ now()->addMonth()->toDateString() }}" required></div>
              <div class="col-6 col-md-2"><label class="form-label small mb-0">Insurance renews</label>
                <select name="insurance_renewal_month" class="form-select form-select-sm">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($m === now()->month)>{{ $monthName($m) }}</option>@endforeach</select></div>
              <div class="col-6 col-md-2"><label class="form-label small mb-0">Licence renews</label>
                <select name="licence_renewal_month" class="form-select form-select-sm">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($m === 9)>{{ $monthName($m) }}</option>@endforeach</select></div>
              <div class="col-md-8">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="take_from_growth_fund" value="1" id="take-{{ $plan->id }}" checked>
                  <label class="form-check-label small" for="take-{{ $plan->id }}">Take the LKR {{ Money::whole($plan->down_payment) }} down payment from the Business growth fund</label>
                </div>
              </div>
              <div class="col-md-4 d-flex gap-2"><button class="btn btn-success btn-sm flex-fill">Confirm purchase</button><button type="button" class="btn btn-outline-secondary btn-sm" onclick="this.form.reset()" data-bs-toggle="collapse" data-bs-target="#buy-plan-{{ $plan->id }}">Cancel</button></div>
            </form>
          </div>
        @endif
      @endif
    </div>
  @empty
    <div class="bf-card p-4 text-center text-muted mb-3">
      No vehicle plans yet.@if($canEdit) Click <strong>+ New plan</strong> and enter the price, down payment and the leasing company's monthly installment.@endif
    </div>
  @endforelse

  <div class="bf-scope mb-3">
    These figures are estimates based on past results and the numbers you enter. Check the final finance terms with the leasing company, and ask your accountant about tax and how the vehicle should be recorded, before you commit.
  </div>
</div>
@endsection
