@php
  $map = ['paid' => ['success', 'Paid'], 'partial' => ['info', 'Partial'], 'overdue' => ['danger', 'Overdue'], 'pending' => ['secondary', 'Pending']];
  [$cls, $label] = $map[$status] ?? ['secondary', ucfirst($status)];
@endphp
<span class="badge text-bg-{{ $cls }}">{{ $label }}</span>
