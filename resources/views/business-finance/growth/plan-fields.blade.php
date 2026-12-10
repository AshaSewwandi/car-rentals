{{-- Shared plan form fields. $plan is null for a new plan. --}}
@php $val = fn ($field, $default = '') => old($field, $plan?->{$field} ?? $default); @endphp
<div class="row g-2">
  <div class="col-12 col-md-4">
    <label class="form-label small mb-0">Plan name</label>
    <input type="text" name="name" maxlength="120" class="form-control form-control-sm" value="{{ $val('name') }}" placeholder="e.g. Suzuki Wagon R 2019" required>
  </div>
  <div class="col-6 col-md-2">
    <label class="form-label small mb-0">Vehicle price (LKR)</label>
    <input type="number" step="0.01" min="1" name="vehicle_price" class="form-control form-control-sm" value="{{ $val('vehicle_price') }}" required>
  </div>
  <div class="col-6 col-md-2">
    <label class="form-label small mb-0">Down payment (LKR)</label>
    <input type="number" step="0.01" min="0" name="down_payment" class="form-control form-control-sm" value="{{ $val('down_payment') }}" required>
  </div>
  <div class="col-6 col-md-2">
    <label class="form-label small mb-0">Monthly installment</label>
    <input type="number" step="0.01" min="0" name="monthly_installment" class="form-control form-control-sm" value="{{ $val('monthly_installment') }}" required>
  </div>
  <div class="col-6 col-md-2">
    <label class="form-label small mb-0">Number of months</label>
    <input type="number" step="1" min="1" max="120" name="installment_months" class="form-control form-control-sm" value="{{ $val('installment_months', 60) }}" required>
  </div>
  <div class="col-6 col-md-3">
    <label class="form-label small mb-0">Expected rent per month</label>
    <input type="number" step="0.01" min="0" name="expected_monthly_rent" class="form-control form-control-sm" value="{{ $val('expected_monthly_rent', 60000) }}" required>
  </div>
  <div class="col-6 col-md-3">
    <label class="form-label small mb-0">Repairs &amp; service per month <span class="text-muted">(blank = your average)</span></label>
    <input type="number" step="0.01" min="0" name="expected_monthly_running_cost" class="form-control form-control-sm" value="{{ $val('expected_monthly_running_cost') }}">
  </div>
  <div class="col-6 col-md-3">
    <label class="form-label small mb-0">Insurance per year</label>
    <input type="number" step="0.01" min="0" name="insurance_premium" class="form-control form-control-sm" value="{{ $val('insurance_premium', 0) }}" required>
  </div>
  <div class="col-6 col-md-3">
    <label class="form-label small mb-0">Licence per year</label>
    <input type="number" step="0.01" min="0" name="licence_annual_cost" class="form-control form-control-sm" value="{{ $val('licence_annual_cost', 5000) }}" required>
  </div>
  <div class="col-12">
    <label class="form-label small mb-0">Notes</label>
    <input type="text" name="notes" maxlength="2000" class="form-control form-control-sm" value="{{ $val('notes') }}" placeholder="Leasing company, quote reference, etc.">
  </div>
</div>
