@php
  $map = ['paid' => ['success', 'Paid'], 'partial' => ['info', 'Partial'], 'overdue' => ['danger', 'Overdue'], 'pending' => ['secondary', 'Pending']];
  [$cls, $label] = $map[$status] ?? ['secondary', ucfirst($status)];
  $daysLate = (int) ($daysLate ?? 0);
  if ($status === 'paid' && $daysLate > 0) {
      [$cls, $label] = ['warning', 'Paid late'];
  }
@endphp
<span class="badge text-bg-{{ $cls }}">{{ $label }}</span>
@if($daysLate > 0)
  <small class="text-muted text-nowrap">{{ $daysLate }} {{ $daysLate === 1 ? 'day' : 'days' }} {{ $status === 'paid' ? 'late' : 'overdue' }}</small>
@endif
