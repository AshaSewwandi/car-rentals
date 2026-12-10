@use('App\Services\BusinessFinance\Money')
@php
  $typeLabel = ['insurance' => 'Insurance', 'licence' => 'Licence', 'finance' => 'Lease', 'service' => 'Service'];
@endphp
<tr class="{{ $i['overdue'] ? 'table-danger' : '' }}">
  <td>
    {{ $i['date_known'] ? $i['due']->format('d M Y') : $i['due']->format('M Y') }}
    @if($i['overdue'])
      <span class="badge text-bg-danger">Overdue</span>
    @elseif($i['due']->isSameMonth(now()))
      <span class="badge text-bg-warning">This month</span>
    @endif
  </td>
  <td>
    <span class="badge text-bg-light border">{{ $typeLabel[$i['type']] ?? $i['type'] }}</span>
    {{ $i['label'] }}@if($i['estimate'])<span class="bf-scope"> (estimate)</span>@endif
  </td>
  <td>{{ $i['vehicle'] }}</td>
  <td class="bf-num">{{ Money::whole($i['amount']) }}</td>
  <td class="bf-num">{{ $i['covered'] > 0 ? Money::whole($i['covered']) : '—' }}</td>
  <td class="bf-num fw-semibold {{ $i['to_hold'] > 0 ? '' : 'bf-pos' }}">{{ $i['to_hold'] > 0 ? Money::whole($i['to_hold']) : 'Covered' }}</td>
  <td class="bf-num">{{ $i['to_hold'] > 0 ? Money::whole($i['per_month']) . ($i['months_left'] > 1 ? ' × ' . $i['months_left'] : '') : '—' }}</td>
</tr>
