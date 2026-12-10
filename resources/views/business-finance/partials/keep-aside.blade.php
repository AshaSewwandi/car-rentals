@use('App\Services\BusinessFinance\Money')
{{-- "Money to keep aside": the emergency fund plus known payments coming up. --}}
@php
  $soonEnd = now()->addMonths(3)->endOfMonth();
  $soon = $upcoming->filter(fn ($i) => $i['overdue'] || $i['due']->lessThanOrEqualTo($soonEnd))->values();
  $later = $upcoming->reject(fn ($i) => $i['overdue'] || $i['due']->lessThanOrEqualTo($soonEnd))->values();
  $coveredNow = $soon->sum('covered');
  // Emergency shortfall is part of what to hold now; it is rebuilt over 3 months.
  $holdNow = $soon->sum('to_hold') + $emergency['short'];
  // Overdue items are held in full now, so only upcoming ones are spread per month.
  $perMonth = $upcoming->where('overdue', false)->sum('per_month') + $emergency['per_month'];
  $largest = $emergency['largest_repair'];
@endphp

<div class="bf-card mb-3 bf-hold">
  <div class="card-header px-3 py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span>Money to keep aside</span>
    <span class="bf-scope fw-normal">All business vehicles · emergency fund + payments due in the next 3 months</span>
  </div>
  <div class="p-3">
    <div class="row g-3 mb-3">
      <div class="col-12 col-md-5">
        <div class="bf-hold-big">
          <div class="bf-kpi-label">Keep in the account now</div>
          <div class="bf-kpi-value {{ $holdNow > 0 ? 'bf-neg' : 'bf-pos' }}"><small>LKR</small> {{ Money::whole($holdNow) }}</div>
          <div class="bf-kpi-note">
            @if($emergency['short'] > 0)Emergency fund top-up LKR {{ Money::whole($emergency['short']) }} + @endif
            {{ $soon->count() }} payment(s) due by {{ $soonEnd->format('M Y') }}{{ $soon->where('overdue', true)->count() ? ', including overdue ones' : '' }}.
            @if($coveredNow > 0) LKR {{ Money::whole($coveredNow) }} is already covered by your reserves. @endif
          </div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="bf-kpi-label">Put aside each month</div>
        <div class="bf-kpi-value"><small>LKR</small> {{ Money::whole($perMonth) }}</div>
        <div class="bf-kpi-note">Covers the payments known for the next 12 months{{ $emergency['short'] > 0 ? ' and refills the emergency fund within ' . \App\Services\BusinessFinance\DashboardService::EMERGENCY_REBUILD_MONTHS . ' months' : '' }}, if you start this month.</div>
      </div>
      <div class="col-12 col-md-3 bf-scope">
        Move the money into the matching fund on <a href="{{ route('business-finance.reserves.index') }}">Savings Funds</a> (Emergency, Insurance, Licence or Repairs reserve) so it is not spent by mistake.
      </div>
    </div>

    {{-- Emergency fund: always kept, for breakdowns --}}
    <div class="bf-emergency mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
          <div class="fw-bold">Emergency fund for breakdowns — always keep</div>
          <div class="bf-scope">
            A vehicle can break down at any time. Keep at least <strong>LKR {{ Money::whole($emergency['target']) }}</strong> in the Business emergency reserve, and refill it after using it.
          </div>
        </div>
        <div class="text-end">
          @if($emergency['short'] > 0)
            <span class="badge text-bg-danger">Short by LKR {{ Money::whole($emergency['short']) }}</span>
          @else
            <span class="badge text-bg-success">Fully covered</span>
          @endif
        </div>
      </div>
      @php $pct = $emergency['target'] > 0 ? min(100, max(0, $emergency['balance']) / $emergency['target'] * 100) : 100; @endphp
      <div class="d-flex justify-content-between small mt-2"><span>In the fund: LKR {{ Money::whole($emergency['balance']) }}</span><span>Target: LKR {{ Money::whole($emergency['target']) }}</span></div>
      <div class="progress" style="height: 8px" role="progressbar" aria-label="Emergency fund against target" aria-valuenow="{{ round($pct) }}" aria-valuemin="0" aria-valuemax="100">
        <div class="progress-bar {{ $pct >= 100 ? 'bg-success' : 'bg-danger' }}" style="width: {{ $pct }}%"></div>
      </div>
      <div class="bf-scope mt-1">
        @if($emergency['is_set'])
          Target is the low-balance alert level you set on the emergency reserve.
        @else
          Suggested target: the bigger of your largest repair in the last 12 months
          @if($largest)(LKR {{ Money::whole($largest->amount) }}, {{ $largest->part_name }}, {{ $largest->service_date->format('M Y') }})@endif
          or 3 months of repair costs (LKR {{ Money::whole($emergency['three_month_repairs']) }}). Set your own by editing the emergency reserve's low-balance alert on Savings Funds (full details).
        @endif
        @if($emergency['short'] > 0) Top up LKR {{ Money::whole($emergency['per_month']) }} a month for {{ \App\Services\BusinessFinance\DashboardService::EMERGENCY_REBUILD_MONTHS }} months to refill it. @endif
      </div>
    </div>

    {{-- Known payments --}}
    @if($upcoming->isEmpty())
      <div class="text-muted">No insurance, licence, lease or service payments are due in the next 12 months.</div>
    @else
      <div class="table-responsive">
        <table class="table table-sm bf-table bf-nowrap mb-0">
          <thead>
            <tr>
              <th>Due</th><th>Payment</th><th>Vehicle</th>
              <th class="bf-num">Amount</th><th class="bf-num">Already in reserve</th>
              <th class="bf-num">Still to keep aside</th><th class="bf-num">Put aside / month</th>
            </tr>
          </thead>
          <tbody>
            @forelse($soon as $i)
              @include('business-finance.partials.keep-aside-row', ['i' => $i])
            @empty
              <tr><td colspan="7" class="text-muted">Nothing due in the next 3 months.</td></tr>
            @endforelse
          </tbody>
          @if($later->isNotEmpty())
            <tbody class="collapse" id="hold-later">
              <tr><td colspan="7" class="bf-scope fw-semibold pt-3">Later in the next 12 months</td></tr>
              @foreach($later as $i)
                @include('business-finance.partials.keep-aside-row', ['i' => $i])
              @endforeach
            </tbody>
          @endif
        </table>
      </div>
      @if($later->isNotEmpty())
        <button class="btn btn-link btn-sm px-0 mt-1" type="button" data-bs-toggle="collapse" data-bs-target="#hold-later">
          Show {{ $later->count() }} more payment(s) later in the year
        </button>
      @endif
      <div class="bf-scope mt-1">
        Overdue renewals may already be paid: if so, update the renewal date on the vehicle record and they will drop off.
        Service amounts are estimates from that vehicle's past service bills.
      </div>
    @endif
  </div>
</div>
