@extends('layouts.app')
@section('title', 'Business Finance · Personal money')

@use('App\Services\BusinessFinance\Money')
@php
  $canEdit = auth()->user()->isSuperAdmin();
  $free = $businessCash['free'] ?? null;
  $safe = $free !== null ? max(0, $free) : null;
  $fundNames = ['insurance' => 'Insurance', 'licence' => 'Licence', 'repairs' => 'Service & repairs', 'emergency' => 'Emergency', 'growth' => 'Growth'];
  $fundName = fn ($fund) => $fundNames[$fund?->key] ?? $fund?->name ?? 'a savings fund';
  $mode = old('_form') === 'putback' || request('putback') ? 'putback' : 'took';
  $preLoan = (int) old('owner_drawing_id', request('putback'));
@endphp

@section('content')
@include('business-finance.partials.simple-styles')
<style>
  .sf-src { display: flex; flex-wrap: wrap; gap: .5rem; }
  .sf-src input { display: none; }
  .sf-src label { cursor: pointer; border: 2px solid var(--line); border-radius: 1rem; padding: .7rem 1rem; flex: 1 1 200px; background: #fff; }
  .sf-src label b { display: block; }
  .sf-src input:checked + label { border-color: #1d4ed8; background: #eff6ff; }
  .sf-tabs { display: inline-flex; background: #f1f5f9; border-radius: 999px; padding: .25rem; gap: .25rem; margin-bottom: 1rem; }
  .sf-tabs input { display: none; }
  .sf-tabs label { cursor: pointer; padding: .45rem 1rem; border-radius: 999px; font-weight: 700; font-size: .9rem; color: #475569; }
  .sf-tabs input:checked + label { background: #fff; color: #1d4ed8; box-shadow: 0 1px 4px rgba(15,23,42,.1); }
</style>

<div class="bf-page sf">
  @include('business-finance.partials.header')

  <section class="sf-hero">
    <h1><i class="bi bi-person-heart"></i> Personal money</h1>
    <div class="sub mt-1 mb-3">
      Money you take from the business for yourself or your family, and money you put back later.
      Write both down every time, so business and personal money never get mixed up. Neither is a business cost or income.
    </div>
    <div class="row g-2 align-items-stretch">
      <div class="col-6 col-lg-3">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-box-arrow-up-right"></i> Taken this month</div>
          <div class="val"><small>LKR</small>{{ Money::whole($thisMonth) }}</div>
          <div class="small" style="opacity:.8">{{ $fresh ? 'Since ' . $fresh->format('d M Y') : 'This year' }}, after money put back: LKR {{ Money::whole($sinceStart) }}</div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-box-arrow-in-down-left"></i> Put back this month</div>
          <div class="val"><small>LKR</small>{{ Money::whole($putBackThisMonth) }}</div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="sf-stat">
          <div class="lbl"><i class="bi bi-hourglass-split"></i> Still to put back</div>
          <div class="val"><small>LKR</small>{{ Money::whole($owed) }}</div>
          <div class="small" style="opacity:.8">{{ $openLoans->count() }} {{ $openLoans->count() === 1 ? 'loan' : 'loans' }} from the business</div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="sf-stat result">
          <div class="lbl"><i class="bi bi-shield-check"></i> Safe to take now</div>
          @if($safe === null)
            <div class="val" style="font-size:1.3rem">Not known</div>
            <div class="small sf-muted">Set the fresh start on the Overview page to see this.</div>
          @else
            <div class="val {{ $safe > 0 ? 'sf-good' : '' }}"><small>LKR</small>{{ Money::whole($safe) }}</div>
            <div class="small sf-muted">{{ $safe > 0 ? 'Business cash not kept in a savings fund.' : 'Nothing spare yet. Taking money now would use cash the business needs.' }}</div>
          @endif
        </div>
      </div>
    </div>
  </section>

  @if(session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger py-2">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

  <div class="row g-3">
    @if($canEdit)
      <div class="col-12 col-lg-6">
        <div class="sf-card" id="pm-card">
          <div class="sf-tabs" role="tablist">
            <input type="radio" name="pm-mode" id="m-took" value="took" @checked($mode === 'took')>
            <label for="m-took"><i class="bi bi-box-arrow-up-right"></i> I took money</label>
            <input type="radio" name="pm-mode" id="m-back" value="putback" @checked($mode === 'putback')>
            <label for="m-back"><i class="bi bi-box-arrow-in-down-left"></i> I put money back</label>
          </div>

          {{-- Took money --}}
          <form method="post" action="{{ route('business-finance.drawings.store') }}" id="took-form" @if($mode !== 'took') hidden @endif>
            @csrf
            <div class="row g-2">
              <div class="col-6">
                <label class="form-label small fw-semibold" for="w-amount">How much? (LKR)</label>
                <input id="w-amount" type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('_form') ? '' : old('amount') }}" required>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold" for="w-date">When?</label>
                <input id="w-date" type="date" name="date" class="form-control" value="{{ now()->toDateString() }}" required>
              </div>
              <div class="col-12">
                <label class="form-label small fw-semibold" for="w-purpose">What for?</label>
                <input id="w-purpose" type="text" name="purpose" maxlength="150" class="form-control" value="{{ old('purpose') }}" placeholder="e.g. Household, hospital, school fees" required>
              </div>
              <div class="col-12">
                <div class="form-check p-2 ps-5 rounded-3" style="background:#fffbeb">
                  <input class="form-check-input" type="checkbox" name="to_repay" value="1" id="w-loan" @checked(old('to_repay'))>
                  <label class="form-check-label" for="w-loan"><b>I will put this back</b> <span class="sf-muted">(a loan from the business, e.g. for an emergency)</span></label>
                </div>
              </div>
              <div class="col-12">
                <div class="form-label small fw-semibold">Where did the money come from?</div>
                <div class="sf-src">
                  <input type="radio" name="source" value="cash" id="s-cash" checked>
                  <label for="s-cash"><b><i class="bi bi-wallet2"></i> Business cash</b><span class="sf-muted">The normal choice</span></label>
                  <input type="radio" name="source" value="reserve" id="s-fund">
                  <label for="s-fund"><b><i class="bi bi-piggy-bank"></i> A savings fund</b><span class="sf-muted">Only if you really must</span></label>
                </div>
              </div>
              <div class="col-12 js-fund" hidden>
                <label class="form-label small fw-semibold" for="w-fund">Which savings fund?</label>
                <select id="w-fund" name="reserve_fund_id" class="form-select">
                  @foreach($funds as $line)
                    <option value="{{ $line['fund']->id }}">{{ $fundName($line['fund']) }} (LKR {{ Money::whole($line['current']) }})</option>
                  @endforeach
                </select>
                <div class="small mt-1" style="color:#b45309"><i class="bi bi-exclamation-triangle"></i> This fund was saved for a business bill. Put the money back when you can.</div>
              </div>
            </div>
            <div class="d-flex gap-2 mt-3">
              <button class="btn btn-primary rounded-pill px-4"><i class="bi bi-check-lg"></i> Save</button>
              <button type="reset" class="btn btn-outline-secondary rounded-pill px-4">Cancel</button>
            </div>
          </form>

          {{-- Put money back --}}
          <form method="post" action="{{ route('business-finance.drawings.repayments.store') }}" id="back-form" @if($mode !== 'putback') hidden @endif>
            @csrf
            <input type="hidden" name="_form" value="putback">
            <div class="row g-2">
              <div class="col-12">
                <label class="form-label small fw-semibold" for="r-loan">Which money are you putting back?</label>
                <select id="r-loan" name="owner_drawing_id" class="form-select">
                  @foreach($openLoans as $d)
                    <option value="{{ $d->id }}" data-left="{{ round($d->outstanding(), 2) }}" data-fund="{{ $d->source === 'reserve' ? $d->reserve_fund_id : '' }}" @selected($preLoan === $d->id)>
                      {{ $d->purpose }} · {{ $d->date->format('d M Y') }} · LKR {{ Money::whole($d->outstanding()) }} still to put back
                    </option>
                  @endforeach
                  <option value="" data-left="" data-fund="" @selected($openLoans->isEmpty())>Not for a specific withdrawal</option>
                </select>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold" for="r-amount">How much? (LKR)</label>
                <input id="r-amount" type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('_form') ? old('amount') : '' }}" required>
                <div class="small sf-muted mt-1 js-left"></div>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold" for="r-date">When?</label>
                <input id="r-date" type="date" name="date" class="form-control" value="{{ old('_form') ? old('date') : now()->toDateString() }}" max="{{ now()->toDateString() }}" required>
              </div>
              <div class="col-12">
                <div class="form-label small fw-semibold">Where did you put it?</div>
                <div class="sf-src">
                  <input type="radio" name="destination" value="cash" id="d-cash" @checked(old('destination', 'cash') === 'cash')>
                  <label for="d-cash"><b><i class="bi bi-wallet2"></i> Business cash</b><span class="sf-muted">Back with the business money</span></label>
                  <input type="radio" name="destination" value="reserve" id="d-fund" @checked(old('destination') === 'reserve')>
                  <label for="d-fund"><b><i class="bi bi-piggy-bank"></i> Back into a savings fund</b><span class="sf-muted">e.g. the fund it was taken from</span></label>
                </div>
              </div>
              <div class="col-12 js-fund" hidden>
                <label class="form-label small fw-semibold" for="r-fund">Which savings fund?</label>
                <select id="r-fund" name="reserve_fund_id" class="form-select">
                  @foreach($funds as $line)
                    <option value="{{ $line['fund']->id }}" @selected((int) old('reserve_fund_id') === $line['fund']->id)>{{ $fundName($line['fund']) }}</option>
                  @endforeach
                </select>
              </div>
            </div>
            <div class="d-flex gap-2 mt-3">
              <button class="btn btn-success rounded-pill px-4"><i class="bi bi-check-lg"></i> Save</button>
              <button type="reset" class="btn btn-outline-secondary rounded-pill px-4">Cancel</button>
            </div>
          </form>
        </div>
      </div>
    @endif

    <div class="col-12 {{ $canEdit ? 'col-lg-6' : '' }}">
      @if($openLoans->isNotEmpty())
        <div class="sf-card mb-3" style="height:auto">
          <h2><span class="sf-icon" style="background:#fef3c7;color:#b45309"><i class="bi bi-hourglass-split"></i></span> Still to put back</h2>
          <ul class="sf-list">
            @foreach($openLoans as $d)
              @php $pct = (float) $d->amount > 0 ? min(100, $d->repaid() / (float) $d->amount * 100) : 0; @endphp
              <li class="d-block">
                <div class="d-flex justify-content-between gap-2">
                  <span class="fw-semibold">{{ $d->purpose }} <span class="sf-muted fw-normal">· {{ $d->date->format('d M Y') }}</span></span>
                  <b class="text-nowrap">LKR {{ Money::whole($d->outstanding()) }} left</b>
                </div>
                <div class="sf-bar my-1"><div style="width:{{ $pct }}%;background:#059669"></div></div>
                <div class="d-flex justify-content-between small">
                  <span class="sf-muted">LKR {{ Money::whole($d->repaid()) }} of {{ Money::whole($d->amount) }} put back</span>
                  @if($canEdit)<a href="{{ route('business-finance.drawings.index', ['putback' => $d->id]) }}#pm-card">Put money back</a>@endif
                </div>
              </li>
            @endforeach
          </ul>
        </div>
      @endif

      <div class="sf-card" style="height:auto">
        <h2><span class="sf-icon" style="background:#f1f5f9;color:#475569"><i class="bi bi-clock-history"></i></span> Recent personal money</h2>
        @if($recent->isEmpty())
          <div class="sf-muted">Nothing recorded yet.</div>
        @else
          <ul class="sf-list">
            @foreach($recent as $row)
              @php $x = $row['item']; @endphp
              <li>
                @if($row['kind'] === 'out')
                  <i class="bi bi-box-arrow-up-right fs-5" style="color:#7c3aed"></i>
                  <div>
                    <div class="fw-semibold">
                      {{ $x->purpose }}
                      @if($x->to_repay)
                        @if($x->outstanding() > 0)
                          <span class="sf-pill ms-1" style="background:#fef3c7;color:#b45309">Loan · LKR {{ Money::whole($x->outstanding()) }} left</span>
                        @else
                          <span class="sf-pill sf-good ms-1"><i class="bi bi-check-circle"></i> Paid back</span>
                        @endif
                      @endif
                    </div>
                    <div class="sf-muted">
                      Taken {{ $x->date->format('d M Y') }} · {{ $x->source === 'reserve' ? 'from ' . $fundName($x->fund) . ' fund' : 'from business cash' }}
                      @if($fresh && $x->date->lt($fresh)) · history @endif
                    </div>
                  </div>
                  <span class="amt">− LKR {{ Money::whole($x->amount) }}</span>
                  @if($canEdit)
                    <form method="post" action="{{ route('business-finance.drawings.destroy', $x) }}" onsubmit="return confirm('Delete this withdrawal?')">
                      @csrf @method('DELETE')
                      <button class="btn btn-link btn-sm text-danger p-0 ms-1" aria-label="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                  @endif
                @else
                  <i class="bi bi-box-arrow-in-down-left fs-5 sf-good"></i>
                  <div>
                    <div class="fw-semibold">Put back{{ $x->drawing ? ' · ' . $x->drawing->purpose : '' }}</div>
                    <div class="sf-muted">{{ $x->date->format('d M Y') }} · {{ $x->destination === 'reserve' ? 'into ' . $fundName($x->fund) . ' fund' : 'into business cash' }}</div>
                  </div>
                  <span class="amt sf-good">+ LKR {{ Money::whole($x->amount) }}</span>
                  @if($canEdit)
                    <form method="post" action="{{ route('business-finance.drawings.repayments.destroy', $x) }}" onsubmit="return confirm('Delete this money put back?')">
                      @csrf @method('DELETE')
                      <button class="btn btn-link btn-sm text-danger p-0 ms-1" aria-label="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                  @endif
                @endif
              </li>
            @endforeach
          </ul>
        @endif
      </div>
    </div>
  </div>

  <div class="text-center my-4">
    <a class="btn btn-outline-primary rounded-pill px-4" href="{{ route('business-finance.drawings.index', ['view' => 'full']) }}"><i class="bi bi-table"></i> Show full details</a>
  </div>
</div>

@if($canEdit)
<script>
  (function () {
    const card = document.getElementById('pm-card');
    const took = document.getElementById('took-form');
    const back = document.getElementById('back-form');

    // "I took money" / "I put money back"
    card.querySelectorAll('input[name=pm-mode]').forEach(r => r.addEventListener('change', () => {
      took.hidden = !document.getElementById('m-took').checked;
      back.hidden = !document.getElementById('m-back').checked;
    }));

    // Show the fund list only when a savings fund is chosen.
    function syncFund(form, name) {
      const wrap = form.querySelector('.js-fund');
      const sync = () => { wrap.hidden = form.querySelector(`input[name=${name}]:checked`).value !== 'reserve'; };
      form.querySelectorAll(`input[name=${name}]`).forEach(r => r.addEventListener('change', sync));
      form.addEventListener('reset', () => setTimeout(sync));
      sync();
    }
    syncFund(took, 'source');
    syncFund(back, 'destination');

    // Picking a loan fills in what is left, and the fund it came from.
    const loan = document.getElementById('r-loan');
    const amount = document.getElementById('r-amount');
    const left = back.querySelector('.js-left');
    function syncLoan(fill) {
      const opt = loan.selectedOptions[0];
      const max = opt?.dataset.left;
      amount.max = max || '';
      left.textContent = max ? `Up to LKR ${Number(max).toLocaleString()}` : '';
      if (fill && max && !amount.value) amount.value = max;
      if (fill && opt?.dataset.fund) {
        document.getElementById('d-fund').checked = true;
        document.getElementById('r-fund').value = opt.dataset.fund;
        back.querySelector('.js-fund').hidden = false;
      }
    }
    loan.addEventListener('change', () => { amount.value = ''; syncLoan(true); });
    syncLoan(true);
  })();
</script>
@endif
@endsection
