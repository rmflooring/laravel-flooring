{{-- Job link for a thread on the phone: opportunity, or a sale's opportunity --}}
@php
    $ctxUrl = null;
    if ($thread->threadable) {
        $type = class_basename($thread->threadable_type);
        $oppId = $type === 'Opportunity' ? $thread->threadable_id : ($type === 'Sale' ? $thread->threadable->opportunity_id : null);
        $ctxUrl = $oppId ? route('mobile.opportunity.show', $oppId) : null;
    }
@endphp
@if ($thread->context_label)
    @if ($ctxUrl && ($link ?? true))
        <a href="{{ $ctxUrl }}" class="inline-flex items-center gap-1 rounded bg-indigo-50 px-1.5 py-0.5 text-xs font-medium text-indigo-700">{{ $thread->context_label }}</a>
    @else
        <span class="inline-flex items-center rounded bg-indigo-50 px-1.5 py-0.5 text-xs font-medium text-indigo-700">{{ $thread->context_label }}</span>
    @endif
@endif
