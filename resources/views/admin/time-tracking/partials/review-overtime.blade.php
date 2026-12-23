{{-- Approve / approve part / decline a day's overtime. Needs $employee and $day. --}}
<form method="POST" action="{{ route('admin.time-tracking.review-overtime', $employee) }}"
      x-data="{ part: false }" class="flex flex-wrap items-center gap-2">
    @csrf
    <input type="hidden" name="date" value="{{ $day['date']->toDateString() }}">
    <input type="hidden" name="overtime" value="{{ $day['ot_total'] }}">
    <button type="submit" name="decision" value="all" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg" style="background:#16a34a;">
        Approve {{ \App\Services\TimeClockService::hm($day['ot_total']) }} overtime
    </button>
    <button type="button" @click="part = !part" class="px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Approve part</button>
    <span x-show="part" x-cloak class="inline-flex items-center gap-1">
        <input type="number" name="minutes" min="0" max="{{ $day['ot_total'] }}" placeholder="min" class="border border-gray-300 rounded-lg p-1.5 text-xs" style="width:70px">
        <span class="text-xs text-gray-500">minutes</span>
        <button type="submit" name="decision" value="part" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg" style="background:#2563eb;">Save</button>
    </span>
    <button type="submit" name="decision" value="none" onclick="return confirm('Decline this overtime? It will not be paid.')"
            class="px-3 py-1.5 text-xs font-medium rounded-lg border" style="color:#b91c1c;border-color:#fca5a5;background:#fff;">Decline</button>
    <input type="text" name="note" placeholder="Note (optional)" class="border border-gray-300 rounded-lg p-1.5 text-xs" style="width:180px">
</form>
