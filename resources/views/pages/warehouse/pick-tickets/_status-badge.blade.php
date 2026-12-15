@php
    // Pass 'fulfillment' (pickup|delivery) so a finished pickup reads "Picked Up".
    $color = \App\Models\PickTicket::STATUS_COLORS[$status] ?? '#6b7280';
    $label = \App\Models\PickTicket::labelFor($status, $fulfillment ?? null);
@endphp
<span class="badge"
      style="background-color: {{ $color }}; color: #fff; font-size: .75rem; font-weight: 500; padding: .3em .65em;">
    {{ $label }}
</span>
