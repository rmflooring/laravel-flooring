<x-admin-layout>

    <div class="py-6">
		<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 estimate-normal-container">

            {{-- Page Header (outside the edit form — delete forms cannot be nested inside it) --}}
            <div class="flex items-center justify-between mb-6" x-data="{ showDelete: false }">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Edit Sale</h1>
                    <p class="text-sm text-gray-600">Status:
                        @if($sale->status === 'sent')
                            <button type="button"
                                    onclick="window.dispatchEvent(new Event('open-sent-email-modal'))"
                                    class="inline-flex items-center gap-1 font-semibold text-sky-700 underline decoration-dotted underline-offset-2 cursor-pointer hover:text-sky-900">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                                Sent
                            </button>
                        @else
                            <span class="font-semibold">{{ ucwords(str_replace('_', ' ', $sale->status)) }}</span>
                        @endif
                    </p>
                </div>
@if (session('success'))
    <div class="mb-4 p-4 text-green-800 bg-green-100 border border-green-200 rounded-lg rounded-lg">
        {{ session('success') }}
    </div>
@endif
@can('view purchase orders')
    @include('pages.sales.partials.detached-po-lines')
@endcan

                <div class="flex items-center gap-2">

                @can('delete sales')
                @if ($deleteBlockReason)
                    {{-- Blocked: greyed trash icon with tooltip --}}
                    <span title="{{ $deleteBlockReason }}"
                          class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 text-gray-300 cursor-not-allowed">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                    </span>
                @else
                    {{-- Active trash toggle --}}
                    <button type="button" @click="showDelete = !showDelete"
                            :title="showDelete ? 'Cancel delete' : 'Delete this sale'"
                            :class="showDelete ? 'text-red-600 bg-red-50 border-red-300' : 'text-gray-400 bg-white border-gray-200 hover:border-red-300 hover:text-red-500'"
                            class="inline-flex items-center justify-center w-9 h-9 rounded-lg border transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                    </button>

                    {{-- Inline delete confirmation strip --}}
                    <div x-show="showDelete" x-cloak
                         class="flex items-center gap-2 px-3 py-1.5 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                        <span class="font-medium">Delete Sale #{{ $sale->sale_number }}?</span>
                        <form method="POST" action="{{ route('pages.sales.destroy', $sale) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="font-semibold underline hover:text-red-900">Yes</button>
                        </form>
                        <button type="button" @click="showDelete = false" class="font-semibold underline hover:text-red-900">No</button>
                        @role('admin')
                        <span class="text-red-300 mx-1">|</span>
                        <form method="POST" action="{{ route('pages.sales.force-destroy', $sale) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="font-semibold underline hover:text-red-900" title="Permanently delete — cannot be undone">Permanent</button>
                        </form>
                        @endrole
                    </div>
                @endif
                @endcan

@if($sale->opportunity_id)
<a href="{{ route('pages.opportunities.show', $sale->opportunity_id) }}"
   title="Back to Opportunity"
   class="inline-flex items-center gap-1.5 px-3 py-2.5 text-sm font-medium text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-lg hover:bg-indigo-100 focus:outline-none focus:ring-4 focus:ring-indigo-200">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/>
    </svg>
    Opportunity
</a>
@endif
<a href="{{ route('pages.sales.show', $sale) }}"
  class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200">
  ← View Sale
</a>

<button type="submit" form="sale-edit-form"
  class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
  Save Sale
</button>
<button type="button"
  onclick="window.dispatchEvent(new CustomEvent('open-send-email-modal'))"
  class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-purple-700 rounded-lg hover:bg-purple-800 focus:outline-none focus:ring-4 focus:ring-purple-300">
  Send Email
</button>
<div class="relative" x-data="{ pdfOpen: false }">
    <button type="button" @click="pdfOpen = !pdfOpen" @click.outside="pdfOpen = false"
            class="inline-flex items-center gap-1.5 px-5 py-2.5 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z"/>
        </svg>
        Print PDF
        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>
    <div x-show="pdfOpen" x-cloak
         class="absolute left-0 mt-1 w-52 bg-white border border-gray-200 rounded-lg shadow-lg z-50 py-1">
        <a href="{{ route('pages.sales.pdf', $sale) }}" target="_blank"
           class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
            Detailed — full pricing
        </a>
        <a href="{{ route('pages.sales.pdf', $sale) }}?format=simple" target="_blank"
           class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
            Simple — descriptions only
        </a>
        <a href="{{ route('pages.sales.pdf', $sale) }}?format=room_totals" target="_blank"
           class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
            Room Totals — totals per room
        </a>
    </div>
</div>
@can('create purchase orders')
@if($sale->status === 'approved')
<a href="{{ route('pages.sales.purchase-orders.create', $sale) }}"
   class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-green-700 rounded-lg hover:bg-green-800 focus:outline-none focus:ring-4 focus:ring-green-300">
    + Create PO
</a>
@else
<span title="Sale must be approved before creating a PO"
      class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-gray-400 bg-gray-100 rounded-lg cursor-not-allowed border border-gray-200">
    + Create PO
</span>
@endif
@endcan
				<a href="{{ route('pages.sales.profits.show', $sale->id) }}"
  class="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-gray-700 border border-gray-300 hover:bg-gray-50">
  <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 1.12-3 2.5S10.343 13 12 13s3 1.12 3 2.5S13.657 18 12 18m0-10v10m0-10V6m0 12v2" />
  </svg>
  Profits
</a>
					<button id="toggle-wide-mode" type="button"
  class="inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
  Wide Mode
</button>


                </div>
            </div>

            {{-- Change order banner --}}
            @php
                $openChangeOrder = $sale->changeOrders->whereIn('status', ['draft', 'sent'])->first();
                $latestApprovedChangeOrder = $openChangeOrder ? null : $sale->changeOrders->firstWhere('status', 'approved');
            @endphp
            @if ($openChangeOrder)
                <div class="mb-6 flex items-start gap-3 p-4 text-amber-800 bg-amber-50 border border-amber-200 rounded-lg dark:bg-amber-900/20 dark:border-amber-800 dark:text-amber-300">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                    </svg>
                    <p class="text-sm">
                        <strong>Change Order {{ $openChangeOrder->co_number }} is currently in progress</strong> on this sale — totals may change once it's approved.
                        <a href="{{ route('pages.sales.show', $sale) }}#change-orders" class="underline font-medium">View change order</a>
                    </p>
                </div>
            @elseif ($latestApprovedChangeOrder)
                <div class="mb-6 flex items-start gap-3 p-4 text-blue-800 bg-blue-50 border border-blue-200 rounded-lg dark:bg-blue-900/20 dark:border-blue-800 dark:text-blue-300">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/>
                    </svg>
                    <p class="text-sm">
                        This sale includes <strong>approved Change Order {{ $latestApprovedChangeOrder->co_number }}</strong> — the totals shown reflect that change.
                        <a href="{{ route('pages.sales.show', $sale) }}#change-orders" class="underline font-medium">View change order</a>
                    </p>
                </div>
            @endif

            {{-- Main edit form starts here, after the header, so delete forms above are not nested inside it --}}
            <form id="sale-edit-form" method="POST" action="{{ route('pages.sales.update', $sale->id) }}">
            @csrf
            @method('PUT')

            {{-- Sale Header Card --}}
            <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-4">Customer & Job Information</h2>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

{{-- Left Column --}}
<div class="space-y-4">
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Parent Customer</label>
        <input type="text" name="parent_customer_name"
               value="{{ old('parent_customer_name', $sale->customer_name) }}"
               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
               placeholder="Restoration Company Name">
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Customer PO #</label>
        <input type="text" name="customer_po"
               value="{{ old('customer_po', $sale->customer_po) }}"
               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
               placeholder="Customer PO number">
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Project Manager (PM)</label>
        <input type="text" name="pm_name"
               value="{{ old('pm_name', $sale->pm_name) }}"
               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
               placeholder="PM Name">
    </div>

{{-- Salespersons row --}}
{{-- Salespersons row --}}
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Salesperson 1</label>
        <select name="salesperson_1_employee_id"
          class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg block w-full p-2.5">
            <option value="">Select</option>
            @foreach($employees as $emp)
                <option value="{{ $emp->id }}"
                  @selected(old('salesperson_1_employee_id', $sale->salesperson_1_employee_id) == $emp->id)>
                    {{ $emp->first_name }} {{ $emp->last_name }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Salesperson 2</label>
        <select name="salesperson_2_employee_id"
          class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg block w-full p-2.5">
            <option value="">Select</option>
            @foreach($employees as $emp)
                <option value="{{ $emp->id }}"
                  @selected(old('salesperson_2_employee_id', $sale->salesperson_2_employee_id) == $emp->id)>
                    {{ $emp->first_name }} {{ $emp->last_name }}
                </option>
            @endforeach
        </select>
    </div>
</div>
	</div>

                    {{-- Right Column --}}
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block mb-1 text-sm font-medium text-gray-700">Job Number</label>
                                <input type="text" name="job_number"
                                        value="{{ old('job_number', $sale->job_no) }}"
                                    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                    placeholder="e.g. 12345">
                            </div>

                            <div class="md:col-span-2">
                                <label class="block mb-1 text-sm font-medium text-gray-700">Job Name</label>
<input type="text" name="job_name"
    value="{{ old('job_name', $sale->job_name) }}"
    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
    placeholder="e.g. Smith - Water Damage Repair">
                            </div>
                        </div>

                        <div>
                            <label class="block mb-1 text-sm font-medium text-gray-700">Sale Number</label>
<input
  type="text"
  value="{{ $sale->sale_number ?? '' }}"
  class="bg-gray-100 border border-gray-300 text-gray-900 text-sm rounded-lg block w-full p-2.5 cursor-not-allowed"
  disabled
/>
<input type="hidden" name="sale_number" value="{{ $sale->sale_number ?? '' }}">
<p class="mt-1 text-xs text-gray-500">
  Automatically assigned by the system.
</p>

							<p class="mt-1 text-xs text-gray-500">
								Automatically assigned when the sale is saved.
							</p>
                        </div>

                        <div class="border-t pt-4">
                            <h3 class="text-sm font-semibold text-gray-900 mb-3">Homeowner</h3>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Name</label>
                                    <input type="text" name="homeowner_name"
  value="{{ old('homeowner_name', $sale->homeowner_name ?? '') }}"
                                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                        placeholder="Homeowner Name">
                                </div>

                                <div>
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Phone</label>
                                    <input type="text" name="homeowner_phone"
                                            value="{{ old('homeowner_phone', $sale->job_phone ?? '') }}"
                                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                        placeholder="Phone Number">
                                </div>

                                <div>
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Mobile</label>
                                    <input type="text" name="homeowner_mobile"
                                            value="{{ old('homeowner_mobile', $sale->job_mobile ?? '') }}"
                                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                        placeholder="Mobile Number">
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Email</label>
                                    <input type="email" name="homeowner_email"
                                            value="{{ old('homeowner_email', $sale->job_email ?? '') }}"
                                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                        placeholder="email@example.com">
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Job Address</label>
                                    <textarea name="job_address" rows="3"    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" placeholder="Full job address">{{ old('job_address', $sale->job_address) }}</textarea>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
</div> {{-- end max-w-7xl container --}}

{{-- Full-width Sale Builder --}}
<div class="w-full">
  <div id="estimate-builder-padding" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 estimate-normal-container">
	
{{-- Rooms --}}
	@if(app()->environment('local'))
  <div class="px-4 sm:px-6 lg:px-8 xl:px-10 2xl:px-16">
    Rooms loaded: {{ $sale->rooms?->count() ?? 0 }}
  </div>
@endif
	
<div id="rooms-container" class="mt-6 space-y-6">
  @foreach($sale->rooms as $roomIndex => $room)
	<div class="text-xs text-blue-600 mb-2">
  item_types:
  {{ $room->items->pluck('item_type')->unique()->implode(', ') }}
</div>
    @php
      $materials = $room->items->where('item_type', 'material')->values();
      $freight   = $room->items->where('item_type', 'freight')->values();
      $labour    = $room->items->where('item_type', 'labour')->values();
    @endphp

    <div class="room-card w-full bg-white border border-gray-200 rounded-lg shadow-sm overflow-visible"
     data-room-index="{{ $roomIndex }}">
      {{-- Room Header --}}
      <div class="flex items-center justify-between px-6 py-4 border-b">
        <div class="flex items-center gap-3">
          <h2 class="room-title text-lg font-semibold text-gray-900">Room {{ $roomIndex + 1 }}</h2>
        </div>

        <div class="flex items-center gap-2">
          <button type="button"
            class="move-up inline-flex items-center justify-center w-9 h-9 text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
            ↑
          </button>

          <button type="button"
            class="move-down inline-flex items-center justify-center w-9 h-9 text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
            ↓
          </button>

          <button type="button"
            class="delete-room inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 focus:outline-none focus:ring-4 focus:ring-red-300">
            Delete Room
          </button>
        </div>
      </div>

      <div class="p-6 space-y-8">
        {{-- Room Name --}}
        <div>
          <label class="block mb-1 text-sm font-medium text-gray-700">Room Name</label>

          <input type="hidden" name="rooms[{{ $roomIndex }}][id]" value="{{ $room->id }}">
          <input type="hidden" class="room-delete-flag" name="rooms[{{ $roomIndex }}][_delete]" value="0">

          <input type="text"
            name="rooms[{{ $roomIndex }}][room_name]"
            value="{{ old("rooms.$roomIndex.room_name", $room->room_name) }}"
            class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
            placeholder="e.g. Living Room">

          <input type="hidden" class="room-subtotal-materials-input" name="rooms[{{ $roomIndex }}][subtotal_materials]" value="{{ number_format((float)($room->subtotal_materials ?? 0), 2, '.', '') }}">
          <input type="hidden" class="room-subtotal-freight-input" name="rooms[{{ $roomIndex }}][subtotal_freight]" value="{{ number_format((float)($room->subtotal_freight ?? 0), 2, '.', '') }}">
          <input type="hidden" class="room-subtotal-labour-input" name="rooms[{{ $roomIndex }}][subtotal_labour]" value="{{ number_format((float)($room->subtotal_labour ?? 0), 2, '.', '') }}">
          <input type="hidden" class="room-total-input" name="rooms[{{ $roomIndex }}][room_total]" value="{{ number_format((float)($room->room_total ?? 0), 2, '.', '') }}">
        </div>

        {{-- Materials --}}
<div>
  <div class="flex items-center justify-between mb-3">
    <div class="flex items-center gap-2">
      <h3 class="text-sm font-semibold text-gray-900">Materials</h3>
      <button type="button" data-order-qty-toggle
        class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium rounded-full border transition-colors"></button>
    </div>
    <button type="button"
      class="add-material-row inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
      + Add Material Row
    </button>
  </div>

 		<div class="border border-gray-200 rounded-lg overflow-x-auto overflow-y-visible">
        <table class="min-w-full text-sm text-left text-gray-700">
        <thead class="text-xs text-gray-700 uppercase bg-gray-50">
        <tr>
          <th class="px-3 py-3">Product Type</th>
          <th class="px-3 py-3">Qty</th>
          <th class="px-3 py-3" data-order-qty-header>Order Qty</th>
          <th class="px-3 py-3">Unit</th>
          <th class="px-3 py-3">Manufacturer</th>
          <th class="px-3 py-3">Style</th>
          <th class="px-3 py-3">Color / Item #</th>
          <th class="px-3 py-3">PO Notes</th>
          <th class="px-3 py-3">Sell</th>
		  <th class="px-3 py-3 w-28 text-right">Total</th>
          <th class="px-3 py-3">Order</th>
		  <th class="px-3 py-3">Action</th>

        </tr>
      </thead>

      <tbody class="materials-tbody">
  @foreach($materials as $i => $item)
    <tr class="bg-white border-t">
      <td class="px-3 py-2 relative">
        <input type="hidden" name="rooms[{{ $roomIndex }}][materials][{{ $i }}][id]" value="{{ $item->id }}">
		  <input type="hidden"
  name="rooms[{{ $roomIndex }}][materials][{{ $i }}][line_item_order]"
  class="js-line-item-order"
  value="{{ $item->line_item_order ?? ($i + 1) }}">

        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][product_type]"
          value="{{ old("rooms.$roomIndex.materials.$i.product_type", $item->product_type) }}"
          class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          autocomplete="off"
          data-product-type-input>
        <div class="hidden absolute left-0 top-full z-50 mt-1 w-44 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
          data-product-type-dropdown>
          <ul class="py-1 text-sm text-gray-700" data-product-type-options></ul>
        </div>
      </td>

      <td class="px-3 py-2">
        @php
          $poStatus = $itemPoStatusMap[$item->id] ?? null;
          $qtyStyle = match($poStatus) {
              'delivered' => 'background-color:#0f766e; border-color:#0f766e; color:#ffffff;',
              'received'  => 'background-color:#bbf7d0; border-color:#4ade80; color:#166534;',
              'ordered'   => 'background-color:#fef9c3; border-color:#fde047; color:#854d0e;',
              'pending'   => 'background-color:#ffedd5; border-color:#fdba74; color:#9a3412;',
              default     => '',
          };
          $useBoxQty  = $item->productStyle?->use_box_qty;
          $unitsPer   = (float)($item->productStyle?->units_per ?? 0);
          // Box alignment is judged on Order Qty (what goes on the PO), falling back to Qty
          $orderQtyRaw = old("rooms.$roomIndex.materials.$i.order_qty", $item->order_qty);
          $currentQty = (float)(($orderQtyRaw !== null && $orderQtyRaw !== '') ? $orderQtyRaw : old("rooms.$roomIndex.materials.$i.quantity", $item->quantity));
          $boxAligned = $useBoxQty && $unitsPer > 0 && $currentQty > 0
              && abs(round($currentQty / $unitsPer) * $unitsPer - $currentQty) < 0.001;
        @endphp
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][quantity]"
          value="{{ old("rooms.$roomIndex.materials.$i.quantity", $item->quantity) }}"
          class="w-24 border rounded-lg p-2"
          @if($boxAligned) style="background-color:#fed7aa; border-color:#fb923c;" @endif>
        @if(isset($rtvCreditSaleItemIds[$item->id]))
          <div class="mt-1 flex items-center gap-1">
            <span class="inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium" style="background-color:#fef3c7; color:#92400e; white-space:nowrap;">RTV credit</span>
            <button type="button" class="js-apply-order-qty text-xs text-blue-600 hover:underline" title="Copy order qty to sale quantity" style="white-space:nowrap;">→ qty</button>
          </div>
        @endif
      </td>

      <td class="px-3 py-2" data-order-qty-cell>
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][order_qty]"
          value="{{ old("rooms.$roomIndex.materials.$i.order_qty", $item->order_qty !== null ? $item->order_qty : '') }}"
          placeholder="—"
          class="w-24 border rounded-lg p-2 js-order-qty-input"
          @if($qtyStyle) data-po-status="{{ $poStatus }}" @endif
          style="{{ $qtyStyle ?: 'background-color:#eef2ff; border-color:#a5b4fc;' }}">
      </td>

      <td class="px-3 py-2">
  <input type="text"
    name="rooms[{{ $roomIndex }}][materials][{{ $i }}][unit]"
    value="{{ old("rooms.$roomIndex.materials.$i.unit", $item->unit) }}"
    class="w-14 bg-gray-50 border border-gray-300 rounded-lg p-2">

  <input type="hidden"
    name="rooms[{{ $roomIndex }}][materials][{{ $i }}][cost_price]"
    value="{{ old("rooms.$roomIndex.materials.$i.cost_price", number_format((float)($item->cost_price ?? 0), 2, '.', '')) }}"
    class="material-cost-price-input">

  <input type="hidden"
    name="rooms[{{ $roomIndex }}][materials][{{ $i }}][cost_total]"
    value="{{ old("rooms.$roomIndex.materials.$i.cost_total", number_format((float)($item->cost_total ?? 0), 2, '.', '')) }}"
    class="material-cost-total-input">
</td>

      <td class="px-3 py-2 relative">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][manufacturer]"
          value="{{ old("rooms.$roomIndex.materials.$i.manufacturer", $item->manufacturer) }}"
          class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          autocomplete="off"
          data-manufacturer-input>
        <div class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
          data-manufacturer-dropdown>
          <ul class="py-1 text-sm text-gray-700" data-manufacturer-options></ul>
        </div>
      </td>

      <td class="px-3 py-2 relative">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][style]"
          value="{{ old("rooms.$roomIndex.materials.$i.style", $item->style) }}"
          class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          autocomplete="off"
          data-product-line-id="{{ $item->product_line_id }}"
          data-style-input>
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][product_line_id]"
          class="js-product-line-id-input"
          value="{{ $item->product_line_id }}">
        <div class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
          data-style-dropdown>
          <ul class="py-1 text-sm text-gray-700" data-style-options></ul>
        </div>
      </td>

      <td class="px-3 py-2 relative">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][color_item_number]"
          value="{{ old("rooms.$roomIndex.materials.$i.color_item_number", $item->color_item_number) }}"
          class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          autocomplete="off"
          data-product-style-id="{{ $item->product_style_id }}"
          data-use-box-qty="{{ $item->productStyle?->use_box_qty ? '1' : '0' }}"
          data-units-per="{{ $item->productStyle?->units_per ?? '' }}"
          data-color-input>
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][product_style_id]"
          class="js-product-style-id-input"
          value="{{ $item->product_style_id }}">
        <div class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-md shadow-lg hidden"
          data-color-dropdown>
          <ul class="py-1 max-h-56 overflow-auto" data-color-options></ul>
        </div>
      </td>

      <td class="px-3 py-2">
        <div class="rich-notes-field w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          contenteditable="true" placeholder="PO Notes"
          style="min-height:2rem;cursor:text;">{!! old("rooms.$roomIndex.materials.$i.po_notes", $item->po_notes) !!}</div>
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][po_notes]"
          value="{{ old("rooms.$roomIndex.materials.$i.po_notes", $item->po_notes) }}">
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][sell_price]"
          value="{{ old("rooms.$roomIndex.materials.$i.sell_price", fmt_price($item->sell_price)) }}"
          class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2">
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          class="material-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
          value="{{ number_format((float)($item->line_total ?? ((float)$item->quantity * (float)$item->sell_price)), 2, '.', '') }}"
          placeholder="0.00" title="Enter total to back-calculate sell price">
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][line_total]"
          class="material-line-total-input"
          value="{{ number_format((float)($item->line_total ?? ((float)$item->quantity * (float)$item->sell_price)), 2, '.', '') }}">
      </td>

      <td class="px-3 py-2">
  <div class="flex items-center gap-1">
    <button type="button"
      class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">
      ↑
    </button>
    <button type="button"
      class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">
      ↓
    </button>
  </div>
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-2">
    <button type="button"
      class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
      title="Notes">
      <svg class="item-notes-icon w-4 h-4" style="color: {{ ($item->notes || $item->internal_notes) ? '#2563eb' : '#9ca3af' }};" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
    </button>
    <button type="button"
  class="js-copy-line-item text-blue-700 hover:underline"
  data-section="materials">
  Copy
</button>

    <button type="button" class="delete-material-row text-red-600 hover:underline">
      Delete
    </button>
  </div>
</td>


    </tr>
    <tr class="item-notes-row {{ ($item->notes || $item->internal_notes) ? '' : 'hidden' }}">
      <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
        <div class="grid grid-cols-2 gap-4 py-2">
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Customer-facing notes..."
              style="min-height:3rem;cursor:text;">{!! old("rooms.$roomIndex.materials.$i.notes", $item->notes) !!}</div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][materials][{{ $i }}][notes]"
              value="{{ old("rooms.$roomIndex.materials.$i.notes", $item->notes) }}">
          </div>
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Internal staff notes..."
              style="min-height:3rem;cursor:text;">{!! old("rooms.$roomIndex.materials.$i.internal_notes", $item->internal_notes) !!}</div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][materials][{{ $i }}][internal_notes]"
              value="{{ old("rooms.$roomIndex.materials.$i.internal_notes", $item->internal_notes) }}">
          </div>
        </div>
      </td>
    </tr>
  @endforeach
</tbody>

    </table>
  </div>


  {{-- Material row template --}}
  <template class="material-row-template">
    <tr class="bg-white border-t">
      <td class="px-3 py-2 relative">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][product_type]"
          class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="Product Type"
          autocomplete="off"
          data-product-type-input />
		  <input type="hidden"
  name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][line_item_order]"
  class="js-line-item-order"
  value="0">


        <div class="hidden absolute left-0 top-full z-50 mt-1 w-44 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
          data-product-type-dropdown>
          <ul class="py-1 text-sm text-gray-700" data-product-type-options></ul>
        </div>
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][quantity]"
          class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="0">
      </td>

      <td class="px-3 py-2" data-order-qty-cell>
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][order_qty]"
          class="w-24 border rounded-lg p-2"
          placeholder="—"
          style="background-color:#eef2ff; border-color:#a5b4fc;">
      </td>

      <td class="px-3 py-2">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][unit]"
          class="w-14 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="Unit">
      </td>

      <td class="px-3 py-2 relative">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][manufacturer]"
          class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="Manufacturer"
          autocomplete="off"
          data-manufacturer-input />

        <div class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
          data-manufacturer-dropdown>
          <ul class="py-1 text-sm text-gray-700" data-manufacturer-options></ul>
        </div>
      </td>

      <td class="px-3 py-2 relative">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][style]"
          class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="Style"
          autocomplete="off"
          data-style-input />

        <div class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
          data-style-dropdown>
          <ul class="py-1 text-sm text-gray-700" data-style-options></ul>
        </div>
      </td>

      <td class="px-3 py-2 relative">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][color_item_number]"
          class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="Color / Item #"
          autocomplete="off"
          data-color-input />

        <div class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-md shadow-lg hidden"
          data-color-dropdown>
          <ul class="py-1 max-h-56 overflow-auto" data-color-options></ul>
        </div>
      </td>

      <td class="px-3 py-2">
        <div class="rich-notes-field w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
          contenteditable="true" placeholder="PO Notes"
          style="min-height:2rem;cursor:text;"></div>
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][po_notes]">
      </td>

      <td class="px-3 py-2">
        <input type="text" inputmode="decimal"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][sell_price]"
          class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="0.00"
          onblur="if(this.value!==''&&!isNaN(parseFloat(this.value)))this.value=parseFloat(this.value).toFixed(2)">
        <input type="hidden" name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][cost_price]" class="material-cost-price-input" value="0">
        <input type="hidden" name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][cost_total]" class="material-cost-total-input" value="0">
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          class="material-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
          value="0.00" placeholder="0.00" title="Enter total to back-calculate sell price">
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][line_total]"
          class="material-line-total-input" value="0">
      </td>

<td class="px-3 py-2">
  <div class="flex items-center gap-1">
    <button type="button"
      class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↑</button>
    <button type="button"
      class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↓</button>
  </div>
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-2">
    <button type="button"
      class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
      title="Notes">
      <svg class="item-notes-icon w-4 h-4" style="color: #9ca3af;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
    </button>
    <button type="button"
      class="js-copy-line-item text-blue-700 hover:underline"
      data-section="materials">
      Copy
    </button>

    <button type="button" class="delete-material-row text-red-600 hover:underline">
      Delete
    </button>
  </div>
</td>

    </tr>
    <tr class="item-notes-row hidden">
      <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
        <div class="grid grid-cols-2 gap-4 py-2">
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Customer-facing notes..."
              style="min-height:3rem;cursor:text;"></div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][notes]">
          </div>
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Internal staff notes..."
              style="min-height:3rem;cursor:text;"></div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][internal_notes]">
          </div>
        </div>
      </td>
    </tr>
  </template>
</div>

{{-- Freight --}}
<div>
  <div class="flex items-center justify-between mb-3">
    <h3 class="text-sm font-semibold text-gray-900">Freight1</h3>
    <button type="button"
      class="add-freight-row inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
      + Add Freight Row
    </button>
  </div>

  <div class="border border-gray-200 rounded-lg overflow-x-auto overflow-y-visible">
    <table class="min-w-full text-sm text-left text-gray-700">
      <thead class="text-xs text-gray-700 uppercase bg-gray-50">
        <tr>
          <th class="px-3 py-3">Description</th>
<th class="px-3 py-3">Qty</th>
<th class="px-3 py-3">Sell</th>
<th class="px-3 py-3 w-28 text-right">Total</th>
<th class="px-3 py-3">Order</th>
<th class="px-3 py-3">Action</th>
        </tr>
      </thead>

      <tbody class="freight-tbody">
  @foreach($freight as $i => $item)
    @php
      $qty  = (float)($item->quantity ?? 0);
      $sell = (float)($item->sell_price ?? $item->unit_price ?? 0);
      $line = (float)($item->line_total ?? $item->total_price ?? ($qty * $sell));
    @endphp

    <tr class="bg-white border-t">
      <td class="px-3 py-2">
        <div class="relative">
          <input type="hidden" name="rooms[{{ $roomIndex }}][freight][{{ $i }}][id]" value="{{ $item->id }}">
			<input type="hidden"
  name="rooms[{{ $roomIndex }}][freight][{{ $i }}][line_item_order]"
  class="js-line-item-order"
  value="{{ $item->line_item_order ?? ($i + 1) }}">

          <input type="text"
            name="rooms[{{ $roomIndex }}][freight][{{ $i }}][freight_description]"
            value="{{ old("rooms.$roomIndex.freight.$i.freight_description", $item->freight_description ?? $item->item_description ?? '') }}"
            class="w-80 bg-gray-50 border border-gray-300 rounded-lg p-2"
            autocomplete="off"
            data-freight-desc-input>

          <div class="absolute z-50 mt-1 w-80 bg-white border border-gray-200 rounded-lg shadow-lg hidden"
            data-freight-desc-dropdown>
            <ul class="max-h-56 overflow-auto p-1" data-freight-desc-options></ul>
          </div>
        </div>
      </td>

      <td class="px-3 py-2">
  <input type="number" step="any"
    name="rooms[{{ $roomIndex }}][freight][{{ $i }}][quantity]"
    value="{{ old("rooms.$roomIndex.freight.$i.quantity", $qty) }}"
    class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2">

  <input type="hidden"
    name="rooms[{{ $roomIndex }}][freight][{{ $i }}][cost_price]"
    value="{{ old("rooms.$roomIndex.freight.$i.cost_price", number_format((float)($item->cost_price ?? 0), 2, '.', '')) }}"
    class="freight-cost-price-input">

  <input type="hidden"
    name="rooms[{{ $roomIndex }}][freight][{{ $i }}][cost_total]"
    value="{{ old("rooms.$roomIndex.freight.$i.cost_total", number_format((float)($item->cost_total ?? 0), 2, '.', '')) }}"
    class="freight-cost-total-input">
</td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][freight][{{ $i }}][sell_price]"
          value="{{ old("rooms.$roomIndex.freight.$i.sell_price", fmt_price($sell)) }}"
          class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2">
      </td>

      <td class="px-3 py-2">
  <input type="number" step="any"
    class="freight-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
    value="{{ number_format($line, 2, '.', '') }}"
    placeholder="0.00" title="Enter total to back-calculate sell price">
  <input type="hidden"
    name="rooms[{{ $roomIndex }}][freight][{{ $i }}][line_total]"
    class="freight-line-total-input"
    value="{{ number_format($line, 2, '.', '') }}">
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-1">
    <button type="button"
      class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↑</button>
    <button type="button"
      class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↓</button>
  </div>
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-2">
    <button type="button"
      class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
      title="Notes">
      <svg class="item-notes-icon w-4 h-4" style="color: {{ ($item->notes || $item->internal_notes) ? '#2563eb' : '#9ca3af' }};" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
    </button>
    <button type="button"
	  class="js-copy-line-item text-blue-700 hover:underline"
	  data-section="freight">
	  Copy
	</button>

    <button type="button" class="delete-freight-row text-red-600 hover:underline">
      Delete
    </button>
  </div>
</td>
    </tr>
    <tr class="item-notes-row {{ ($item->notes || $item->internal_notes) ? '' : 'hidden' }}">
      <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
        <div class="grid grid-cols-2 gap-4 py-2">
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Customer-facing notes..."
              style="min-height:3rem;cursor:text;">{!! old("rooms.$roomIndex.freight.$i.notes", $item->notes) !!}</div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][freight][{{ $i }}][notes]"
              value="{{ old("rooms.$roomIndex.freight.$i.notes", $item->notes) }}">
          </div>
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Internal staff notes..."
              style="min-height:3rem;cursor:text;">{!! old("rooms.$roomIndex.freight.$i.internal_notes", $item->internal_notes) !!}</div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][freight][{{ $i }}][internal_notes]"
              value="{{ old("rooms.$roomIndex.freight.$i.internal_notes", $item->internal_notes) }}">
          </div>
        </div>
      </td>
    </tr>
  @endforeach
</tbody>
    </table>
  </div>

  <template class="freight-row-template">
    <tr class="bg-white border-t">
      <td class="px-3 py-2">
        <div class="relative">
          <input type="text"
            name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][freight_description]"
            class="w-80 bg-gray-50 border border-gray-300 rounded-lg p-2"
            placeholder="Freight description"
            autocomplete="off"
            data-freight-desc-input>
			<input type="hidden"
  name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][line_item_order]"
  class="js-line-item-order"
  value="0">


          <div class="absolute z-50 mt-1 w-80 bg-white border border-gray-200 rounded-lg shadow-lg hidden"
            data-freight-desc-dropdown>
            <ul class="max-h-56 overflow-auto p-1" data-freight-desc-options></ul>
          </div>
        </div>
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][quantity]"
          class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="0">
      </td>

      <td class="px-3 py-2">
        <input type="text" inputmode="decimal"
          name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][sell_price]"
          class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="0.00"
          onblur="if(this.value!==''&&!isNaN(parseFloat(this.value)))this.value=parseFloat(this.value).toFixed(2)">
        <input type="hidden" name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][cost_price]" class="freight-cost-price-input" value="0">
        <input type="hidden" name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][cost_total]" class="freight-cost-total-input" value="0">
      </td>

      <td class="px-3 py-2">
  <input type="number" step="any"
    class="freight-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
    value="0.00" placeholder="0.00" title="Enter total to back-calculate sell price">
  <input type="hidden"
    name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][line_total]"
    class="freight-line-total-input" value="0">
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-1">
    <button type="button"
      class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↑</button>
    <button type="button"
      class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↓</button>
  </div>
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-2">
    <button type="button"
      class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
      title="Notes">
      <svg class="item-notes-icon w-4 h-4" style="color: #9ca3af;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
    </button>
    <button type="button"
	  class="js-copy-line-item text-blue-700 hover:underline"
	  data-section="freight">
	  Copy
	</button>

    <button type="button" class="delete-freight-row text-red-600 hover:underline">
      Delete
    </button>
  </div>
</td>
    </tr>
    <tr class="item-notes-row hidden">
      <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
        <div class="grid grid-cols-2 gap-4 py-2">
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Customer-facing notes..."
              style="min-height:3rem;cursor:text;"></div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][notes]">
          </div>
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Internal staff notes..."
              style="min-height:3rem;cursor:text;"></div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][freight][__ITEM_INDEX__][internal_notes]">
          </div>
        </div>
      </td>
    </tr>
  </template>
</div>

{{-- Labour --}}
<div>
  <div class="flex items-center justify-between mb-3">
    <div class="flex items-center gap-2">
      <h3 class="text-sm font-semibold text-gray-900">Labour</h3>
      <button type="button" data-order-qty-toggle
        class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium rounded-full border transition-colors"></button>
    </div>
    <button type="button"
      class="add-labour-row inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
      + Add Labour Row
    </button>
  </div>

  <div class="border border-gray-200 rounded-lg overflow-x-auto overflow-y-visible">
    <table class="min-w-full text-sm text-left text-gray-700">
      <thead class="text-xs text-gray-700 uppercase bg-gray-50">
        <tr>
          <th class="px-3 py-3">Labour Type</th>
<th class="px-3 py-3">Qty</th>
<th class="px-3 py-3" data-order-qty-header>Order Qty</th>
<th class="px-3 py-3">Unit</th>
<th class="px-3 py-3">Description</th>
<th class="px-3 py-3">Notes</th>
<th class="px-3 py-3">Sell</th>
<th class="px-3 py-3 w-28 text-right">Total</th>
<th class="px-3 py-3">Order</th>
<th class="px-3 py-3">Action</th>
        </tr>
      </thead>

     <tbody class="labour-tbody">
  @foreach($labour as $i => $item)
    @php
      $qty  = (float)($item->quantity ?? 0);
      $sell = (float)($item->sell_price ?? $item->unit_price ?? 0);
      $line = (float)($item->line_total ?? $item->total_price ?? ($qty * $sell));
    @endphp

    <tr class="bg-white border-t">
  <td class="px-3 py-2 overflow-visible">
    <div class="relative">
      <input type="hidden" name="rooms[{{ $roomIndex }}][labour][{{ $i }}][id]" value="{{ $item->id }}">

      <input type="hidden"
        name="rooms[{{ $roomIndex }}][labour][{{ $i }}][line_item_order]"
        class="js-line-item-order"
        value="{{ $item->line_item_order ?? ($i + 1) }}">

      <input type="text"
        name="rooms[{{ $roomIndex }}][labour][{{ $i }}][labour_type]"
        value="{{ old("rooms.$roomIndex.labour.$i.labour_type", $item->labour_type ?? $item->product_type ?? '') }}"
        class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
        autocomplete="off"
        data-labour-type-input />

      <div class="hidden absolute left-0 top-full z-50 mt-1 w-44 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
        data-labour-type-dropdown>
        <ul class="py-1 text-sm text-gray-700" data-labour-type-options></ul>
      </div>
    </div>
  </td>

  <td class="px-3 py-2">
    @php
      $woStatus = $itemWoStatusMap[$item->id] ?? null;
      $woQtyStyle = match($woStatus) {
          'completed' => 'background-color:#dcfce7; border-color:#86efac;',
          'scheduled' => 'background-color:#fef9c3; border-color:#fde047;',
          'created'   => 'background-color:#ffedd5; border-color:#fdba74;',
          default     => '',
      };
    @endphp
    <input type="number" step="any"
      name="rooms[{{ $roomIndex }}][labour][{{ $i }}][quantity]"
      value="{{ old("rooms.$roomIndex.labour.$i.quantity", $qty) }}"
      class="w-24 border rounded-lg p-2">

    <input type="hidden"
      name="rooms[{{ $roomIndex }}][labour][{{ $i }}][cost_price]"
      value="{{ old("rooms.$roomIndex.labour.$i.cost_price", number_format((float)($item->cost_price ?? 0), 2, '.', '')) }}"
      class="labour-cost-price-input">

    <input type="hidden"
      name="rooms[{{ $roomIndex }}][labour][{{ $i }}][cost_total]"
      value="{{ old("rooms.$roomIndex.labour.$i.cost_total", number_format((float)($item->cost_total ?? 0), 2, '.', '')) }}"
      class="labour-cost-total-input">
  </td>

  <td class="px-3 py-2" data-order-qty-cell>
    <input type="number" step="any"
      name="rooms[{{ $roomIndex }}][labour][{{ $i }}][order_qty]"
      value="{{ old("rooms.$roomIndex.labour.$i.order_qty", $item->order_qty !== null ? $item->order_qty : '') }}"
      placeholder="—"
      class="w-24 border rounded-lg p-2"
      style="{{ $woQtyStyle ?: 'background-color:#eef2ff; border-color:#a5b4fc;' }}">
  </td>

  <td class="px-3 py-2">
    <input type="text"
      name="rooms[{{ $roomIndex }}][labour][{{ $i }}][unit]"
      value="{{ old("rooms.$roomIndex.labour.$i.unit", $item->unit ?? '') }}"
      class="w-14 bg-gray-50 border border-gray-300 rounded-lg p-2"
      data-labour-unit-input>
  </td>

      <td class="px-3 py-2 overflow-visible">
        <div class="relative">
          <input type="text"
            name="rooms[{{ $roomIndex }}][labour][{{ $i }}][description]"
            value="{{ old("rooms.$roomIndex.labour.$i.description", $item->description ?? $item->item_description ?? '') }}"
            class="w-64 bg-gray-50 border border-gray-300 rounded-lg p-2"
            autocomplete="off"
            data-labour-desc-input />

          <div class="hidden absolute left-0 top-full z-50 mt-1 w-64 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
            data-labour-desc-dropdown>
            <ul class="py-1 text-sm text-gray-700" data-labour-desc-options></ul>
          </div>
        </div>
      </td>

      <td class="px-3 py-2">
        <div class="rich-notes-field w-56 bg-gray-50 border border-gray-300 rounded-lg p-2"
          contenteditable="true" placeholder="Notes"
          style="min-height:2rem;cursor:text;">{!! old("rooms.$roomIndex.labour.$i.notes", $item->notes ?? $item->item_notes ?? '') !!}</div>
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][labour][{{ $i }}][notes]"
          value="{{ old("rooms.$roomIndex.labour.$i.notes", $item->notes ?? $item->item_notes ?? '') }}">
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][labour][{{ $i }}][sell_price]"
          value="{{ old("rooms.$roomIndex.labour.$i.sell_price", fmt_price($sell)) }}"
          class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2">
      </td>

      <td class="px-3 py-2">
  <input type="number" step="any"
    class="labour-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
    value="{{ number_format($line, 2, '.', '') }}"
    placeholder="0.00" title="Enter total to back-calculate sell price">
  <input type="hidden"
    name="rooms[{{ $roomIndex }}][labour][{{ $i }}][line_total]"
    class="labour-line-total-input"
    value="{{ number_format($line, 2, '.', '') }}">
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-1">
    <button type="button"
      class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↑</button>
    <button type="button"
      class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↓</button>
  </div>
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-2">
    <button type="button"
      class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
      title="Notes">
      <svg class="item-notes-icon w-4 h-4" style="color: {{ ($item->customer_notes || $item->internal_notes) ? '#2563eb' : '#9ca3af' }};" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
    </button>
    <button type="button"
	  class="js-copy-line-item text-blue-700 hover:underline"
	  data-section="labour">
	  Copy
	</button>

    <button type="button" class="delete-labour-row text-red-600 hover:underline">
      Delete
    </button>
  </div>
</td>
    </tr>
    <tr class="item-notes-row {{ ($item->customer_notes || $item->internal_notes) ? '' : 'hidden' }}">
      <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
        <div class="grid grid-cols-2 gap-4 py-2">
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Customer-facing notes..."
              style="min-height:3rem;cursor:text;">{!! old("rooms.$roomIndex.labour.$i.customer_notes", $item->customer_notes) !!}</div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][labour][{{ $i }}][customer_notes]"
              value="{{ old("rooms.$roomIndex.labour.$i.customer_notes", $item->customer_notes) }}">
          </div>
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Internal staff notes..."
              style="min-height:3rem;cursor:text;">{!! old("rooms.$roomIndex.labour.$i.internal_notes", $item->internal_notes) !!}</div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][labour][{{ $i }}][internal_notes]"
              value="{{ old("rooms.$roomIndex.labour.$i.internal_notes", $item->internal_notes) }}">
          </div>
        </div>
      </td>
    </tr>
  @endforeach
</tbody>
    </table>
  </div>

	{{-- Room Summary --}}
<div class="border-t pt-4 mt-6">
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
      <p class="room-material-label text-xs text-gray-500">Room {{ $roomIndex + 1 }} Material Total</p>
      <p class="room-material-value text-lg font-semibold text-gray-900">
        ${{ number_format((float)($room->subtotal_materials ?? 0), 2) }}
      </p>
    </div>

    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
      <p class="room-freight-label text-xs text-gray-500">Room {{ $roomIndex + 1 }} Freight Total</p>
      <p class="room-freight-value text-lg font-semibold text-gray-900">
        ${{ number_format((float)($room->subtotal_freight ?? 0), 2) }}
      </p>
    </div>

    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
      <p class="room-labour-label text-xs text-gray-500">Room {{ $roomIndex + 1 }} Labour Total</p>
      <p class="room-labour-value text-lg font-semibold text-gray-900">
        ${{ number_format((float)($room->subtotal_labour ?? 0), 2) }}
      </p>
    </div>

    <div class="bg-white border border-gray-200 rounded-lg p-4">
      <p class="room-total-label text-xs text-gray-500">Room {{ $roomIndex + 1 }} Total</p>
      <p class="room-total-value text-lg font-bold text-gray-900">
        ${{ number_format((float)($room->room_total ?? 0), 2) }}
      </p>
    </div>
  </div>
</div>
	
  <template class="labour-row-template">
    <tr class="bg-white border-t">
      <td class="px-3 py-2 overflow-visible">
        <div class="relative">
          <input type="text"
            name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][labour_type]"
            class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
            placeholder="Labour Type"
            autocomplete="off"
            data-labour-type-input />
			
			  <input type="hidden"
  name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][line_item_order]"
  class="js-line-item-order"
  value="0">

          <div class="hidden absolute left-0 top-full z-50 mt-1 w-44 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
            data-labour-type-dropdown>
			

            <ul class="py-1 text-sm text-gray-700" data-labour-type-options></ul>
          </div>
        </div>
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][quantity]"
          class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="0">
      </td>

      <td class="px-3 py-2" data-order-qty-cell>
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][order_qty]"
          class="w-24 border rounded-lg p-2"
          placeholder="—"
          style="background-color:#eef2ff; border-color:#a5b4fc;">
      </td>

      <td class="px-3 py-2">
        <input type="text"
          name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][unit]"
          class="w-14 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="Unit"
          data-labour-unit-input>
      </td>

      <td class="px-3 py-2 overflow-visible">
        <div class="relative">
          <input type="text"
            name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][description]"
            class="w-64 bg-gray-50 border border-gray-300 rounded-lg p-2"
            placeholder="Description"
            autocomplete="off"
            data-labour-desc-input />

          <div class="hidden absolute left-0 top-full z-50 mt-1 w-64 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
            data-labour-desc-dropdown>
            <ul class="py-1 text-sm text-gray-700" data-labour-desc-options></ul>
          </div>
        </div>
      </td>

      <td class="px-3 py-2">
        <div class="rich-notes-field w-56 bg-gray-50 border border-gray-300 rounded-lg p-2"
          contenteditable="true" placeholder="Notes"
          style="min-height:2rem;cursor:text;"></div>
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][notes]">
      </td>

      <td class="px-3 py-2">
        <input type="text" inputmode="decimal"
          name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][sell_price]"
          class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="0.00"
          onblur="if(this.value!==''&&!isNaN(parseFloat(this.value)))this.value=parseFloat(this.value).toFixed(2)">
        <input type="hidden" name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][cost_price]" class="labour-cost-price-input" value="0">
        <input type="hidden" name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][cost_total]" class="labour-cost-total-input" value="0">
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          class="labour-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
          value="0.00" placeholder="0.00" title="Enter total to back-calculate sell price">
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][line_total]"
          class="labour-line-total-input" value="0">
      </td>
		
<td class="px-3 py-2">
  <div class="flex items-center gap-1">
    <button type="button"
      class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↑</button>
    <button type="button"
      class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↓</button>
  </div>
</td>
		
<td class="px-3 py-2">
  <div class="flex items-center gap-2">
    <button type="button"
      class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
      title="Notes">
      <svg class="item-notes-icon w-4 h-4" style="color: #9ca3af;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
    </button>
    <button type="button"
	  class="js-copy-line-item text-blue-700 hover:underline"
	  data-section="labour">
	  Copy
	</button>

    <button type="button" class="delete-labour-row text-red-600 hover:underline">
      Delete
    </button>
  </div>
</td>
    </tr>
    <tr class="item-notes-row hidden">
      <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
        <div class="grid grid-cols-2 gap-4 py-2">
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Customer-facing notes..."
              style="min-height:3rem;cursor:text;"></div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][customer_notes]">
          </div>
          <div>
            <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
              contenteditable="true" placeholder="Internal staff notes..."
              style="min-height:3rem;cursor:text;"></div>
            <input type="hidden"
              name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][internal_notes]">
          </div>
        </div>
      </td>
    </tr>
  </template>
</div>
      </div>
    </div>
  @endforeach
</div>

<template id="room-template">
<div class="room-card w-full bg-white border border-gray-200 rounded-lg shadow-sm overflow-visible" data-room-index="__ROOM_INDEX__">
        {{-- Room Header --}}
        <div class="flex items-center justify-between px-6 py-4 border-b">
            <div class="flex items-center gap-3">
                <h2 class="room-title text-lg font-semibold text-gray-900">Room</h2>
            </div>

            <div class="flex items-center gap-2">
                <button type="button"
                    class="move-up hidden inline-flex items-center justify-center w-9 h-9 text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                    ↑
                </button>

                <button type="button"
                    class="move-down hidden inline-flex items-center justify-center w-9 h-9 text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                    ↓
                </button>

                <button type="button"
                    class="delete-room inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 focus:outline-none focus:ring-4 focus:ring-red-300">
                    Delete Room
                </button>
            </div>
        </div>

        <div class="p-6 space-y-8">
            {{-- Room Name --}}
            <div>
                <label class="block mb-1 text-sm font-medium text-gray-700">Room Name</label>

                <input type="text" name="rooms[__ROOM_INDEX__][room_name]"
                    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                    placeholder="e.g. Living Room">
				<input type="hidden" class="room-delete-flag" name="rooms[__ROOM_INDEX__][_delete]" value="0">

				<input type="hidden" class="room-subtotal-materials-input" name="rooms[__ROOM_INDEX__][subtotal_materials]" value="0.00">
				<input type="hidden" class="room-subtotal-freight-input" name="rooms[__ROOM_INDEX__][subtotal_freight]" value="0.00">
				<input type="hidden" class="room-subtotal-labour-input" name="rooms[__ROOM_INDEX__][subtotal_labour]" value="0.00">
				<input type="hidden" class="room-total-input" name="rooms[__ROOM_INDEX__][room_total]" value="0.00">
            </div>

            {{-- Materials --}}
            <div>
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-gray-900">Materials</h3>
                    <button type="button"
                        class="add-material-row inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
                        + Add Material Row
                    </button>
                </div>

                <div class="border border-gray-200 rounded-lg overflow-x-auto">
                    <table class="min-w-full text-sm text-left text-gray-700">
                        <thead class="text-xs text-gray-700 uppercase bg-gray-50">
                            <tr>
                                <th class="px-3 py-3">Product Type(new)</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Unit</th>
                                <th class="px-3 py-3">Manufacturer</th>
                                <th class="px-3 py-3">Style</th>
                                <th class="px-3 py-3">Color / Item #</th>
                                <th class="px-3 py-3">PO Notes</th>
                                <th class="px-3 py-3">Sell</th>
                                <th class="px-3 py-3 w-28 text-right">Total</th>
								<th class="px-3 py-3">Order</th>
								<th class="px-3 py-3">Action</th>
								</tr>
                        </thead>

                        <tbody class="materials-tbody"></tbody>
                    </table>
                </div>

                {{-- Material row template (outside the table) --}}
<template class="material-row-template">
  <tr class="bg-white border-t">
    <td class="px-3 py-2 relative">
      <input
        type="text"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][product_type]"
        class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="Product Type"
        autocomplete="off"
        data-product-type-input
      />

      <!-- REQUIRED for ordering + renumbering -->
      <input type="hidden"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][line_item_order]"
        class="js-line-item-order"
        value="0" />

      <div
        class="hidden absolute left-0 top-full z-50 mt-1 w-44 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
        data-product-type-dropdown
      >
        <ul class="py-1 text-sm text-gray-700" data-product-type-options></ul>
      </div>
    </td>

    <td class="px-3 py-2">
      <input type="number" step="any"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][quantity]"
        class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="0">
    </td>

    <td class="px-3 py-2">
      <input type="text"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][unit]"
        class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="Unit">
    </td>

    <td class="px-3 py-2 relative">
      <input
        type="text"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][manufacturer]"
        class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="Manufacturer"
        autocomplete="off"
        data-manufacturer-input
      />
      <div
        class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
        data-manufacturer-dropdown
      >
        <ul class="py-1 text-sm text-gray-700" data-manufacturer-options></ul>
      </div>
    </td>

    <td class="px-3 py-2 relative">
      <input
        type="text"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][style]"
        class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="Style"
        autocomplete="off"
        data-style-input
      />
      <input type="hidden"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][product_line_id]"
        class="js-product-line-id-input"
        value="">
      <div
        class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
        data-style-dropdown
      >
        <ul class="py-1 text-sm text-gray-700" data-style-options></ul>
      </div>
    </td>

    <td class="px-3 py-2 relative">
      <input
        type="text"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][color_item_number]"
        class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="Color / Item #"
        autocomplete="off"
        data-color-input
      />
      <input type="hidden"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][product_style_id]"
        class="js-product-style-id-input"
        value="">
      <div
        class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-md shadow-lg"
        data-color-dropdown
      >
        <ul class="py-1 max-h-56 overflow-auto" data-color-options></ul>
      </div>
    </td>

    <td class="px-3 py-2">
      <div class="rich-notes-field w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
        contenteditable="true" placeholder="PO Notes"
        style="min-height:2rem;cursor:text;"></div>
      <input type="hidden"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][po_notes]">
    </td>

    <td class="px-3 py-2">
      <input type="number" step="any"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][sell_price]"
        class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="0.00">
      <input type="hidden" name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][cost_price]" class="material-cost-price-input" value="0">
      <input type="hidden" name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][cost_total]" class="material-cost-total-input" value="0">
    </td>

    <td class="px-3 py-2">
      <input type="number" step="any"
        class="material-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
        value="0.00" placeholder="0.00" title="Enter total to back-calculate sell price">
      <input type="hidden"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][line_total]"
        class="material-line-total-input"
        value="0">
    </td>

    <!-- Order column -->
    <td class="px-3 py-2">
      <div class="flex items-center gap-1">
        <button type="button"
          class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↑</button>
        <button type="button"
          class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↓</button>
      </div>
    </td>

    <!-- Action column -->
    <td class="px-3 py-2">
      <div class="flex items-center gap-2">
        <button type="button"
          class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
          title="Notes">
          <svg class="item-notes-icon w-4 h-4" style="color: #9ca3af;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
          </svg>
        </button>
        <button type="button"
          class="js-copy-line-item text-blue-700 hover:underline"
          data-section="materials">Copy</button>

        <button type="button"
          class="delete-material-row text-red-600 hover:underline">Delete</button>
      </div>
    </td>
  </tr>
  <tr class="item-notes-row hidden">
    <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
      <div class="grid grid-cols-2 gap-4 py-2">
        <div>
          <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
          <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
            contenteditable="true" placeholder="Customer-facing notes..."
            style="min-height:3rem;cursor:text;"></div>
          <input type="hidden" name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][notes]">
        </div>
        <div>
          <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
          <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
            contenteditable="true" placeholder="Internal staff notes..."
            style="min-height:3rem;cursor:text;"></div>
          <input type="hidden" name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][internal_notes]">
        </div>
      </div>
    </td>
  </tr>
</template>

            </div>

            {{-- Freight --}}
            <div>
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-gray-900">Freight2</h3>
                    <button type="button"
                        class="add-freight-row inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
                        + Add Freight Row
                    </button>
                </div>

  <div class="border border-gray-200 rounded-lg overflow-x-auto overflow-y-visible"><table class="min-w-full text-sm text-left text-gray-700">
      <thead class="text-xs text-gray-700 uppercase bg-gray-50">
        <tr>
          <th class="px-3 py-3">Description</th>
			<th class="px-3 py-3">Qty</th>
			<th class="px-3 py-3">Sell</th>
			<th class="px-3 py-3 w-28 text-right">Total</th>
			<th class="px-3 py-3">Order</th>
			<th class="px-3 py-3">Action</th>
        </tr>
      </thead>

      <tbody class="freight-tbody"></tbody>
    </table>
  </div>



                {{-- Freight row template (outside the table) --}}
<template class="freight-row-template">
  <tr class="bg-white border-t">
    <td class="px-3 py-2">
      <div class="relative">
        <input
          type="text"
          name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][freight_description]"
          class="w-80 bg-gray-50 border border-gray-300 rounded-lg p-2"
          placeholder="Freight description"
          autocomplete="off"
          data-freight-desc-input
        >
<input type="hidden"
  name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][line_item_order]"
  class="js-line-item-order"
  value="0">
		  
        <div
          class="absolute z-50 mt-1 w-80 bg-white border border-gray-200 rounded-lg shadow-lg hidden"
          data-freight-desc-dropdown
        >
          <ul class="max-h-56 overflow-auto p-1" data-freight-desc-options></ul>
        </div>
      </div>
    </td>

    <td class="px-3 py-2">
      <input type="number" step="any" name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][quantity]"
        class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="0">
    </td>

    <td class="px-3 py-2">
      <input type="number" step="any" name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][sell_price]"
        class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="0.00">
      <input type="hidden" name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][cost_price]" class="freight-cost-price-input" value="0">
      <input type="hidden" name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][cost_total]" class="freight-cost-total-input" value="0">
    </td>

    <td class="px-3 py-2">
  <input type="number" step="any"
    class="freight-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
    value="0.00" placeholder="0.00" title="Enter total to back-calculate sell price">
  <input type="hidden" name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][line_total]" class="freight-line-total-input" value="0">
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-1">
    <button type="button"
      class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↑</button>
    <button type="button"
      class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↓</button>
  </div>
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-2">
    <button type="button"
      class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
      title="Notes">
      <svg class="item-notes-icon w-4 h-4" style="color: #9ca3af;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
    </button>
    <button type="button"
	  class="js-copy-line-item text-blue-700 hover:underline"
	  data-section="freight">
	  Copy
	</button>

    <button type="button" class="delete-freight-row text-red-600 hover:underline">
      Delete
    </button>
  </div>
</td>
  </tr>
  <tr class="item-notes-row hidden">
    <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
      <div class="grid grid-cols-2 gap-4 py-2">
        <div>
          <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
          <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
            contenteditable="true" placeholder="Customer-facing notes..."
            style="min-height:3rem;cursor:text;"></div>
          <input type="hidden" name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][notes]">
        </div>
        <div>
          <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
          <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
            contenteditable="true" placeholder="Internal staff notes..."
            style="min-height:3rem;cursor:text;"></div>
          <input type="hidden" name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][internal_notes]">
        </div>
      </div>
    </td>
  </tr>
</template>

            </div>

            {{-- Labour --}}
            <div>
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-gray-900">Labour</h3>
                    <button type="button"
                        class="add-labour-row inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
                        + Add Labour Row
                    </button>
                </div>

                <div class="border border-gray-200 rounded-lg overflow-x-auto overflow-y-visible"><table class="min-w-full text-sm text-left text-gray-700">
                        <thead class="text-xs text-gray-700 uppercase bg-gray-50">
                            <tr>
                                <th class="px-3 py-3">Labour Type</th>
								<th class="px-3 py-3">Qty</th>
								<th class="px-3 py-3">Unit</th>
								<th class="px-3 py-3">Description</th>
								<th class="px-3 py-3">Notes</th>
								<th class="px-3 py-3">Sell</th>
								<th class="px-3 py-3 w-28 text-right">Total</th>
								<th class="px-3 py-3">Order</th>
								<th class="px-3 py-3">Action</th>
                            </tr>
                        </thead>

                        <tbody class="labour-tbody"></tbody>
                    </table>
                </div>

                {{-- Labour row template (outside the table) --}}
                <template class="labour-row-template">
                    <tr class="bg-white border-t">
                        <td class="px-3 py-2 overflow-visible">
						  <div class="relative">
							<input
							  type="text"
							  name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][labour_type]"
							  class="w-44 bg-gray-50 border border-gray-300 rounded-lg p-2"
							  placeholder="Labour Type"
							  autocomplete="off"
							  data-labour-type-input
							/>
						<input type="hidden"
						  name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][line_item_order]"
						  class="js-line-item-order"
						  value="0">
							  
							<div
							  class="hidden absolute left-0 top-full z-50 mt-1 w-44 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
							  data-labour-type-dropdown
							>
							  <ul class="py-1 text-sm text-gray-700" data-labour-type-options></ul>
							</div>
						  </div>
						</td>
                        <td class="px-3 py-2">
                            <input type="number" step="any" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][quantity]"
                                class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
                                placeholder="0">
                        </td>
                        <td class="px-3 py-2">
                            <input type="text" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][unit]"
							  class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
							  placeholder="Unit"
							  data-labour-unit-input>
                        </td>
                        <td class="px-3 py-2 overflow-visible">
						  <div class="relative">
							<input
							  type="text"
							  name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][description]"
							  class="w-64 bg-gray-50 border border-gray-300 rounded-lg p-2"
							  placeholder="Description"
							  autocomplete="off"
							  data-labour-desc-input
							/>

							<div
							  class="hidden absolute left-0 top-full z-50 mt-1 w-64 bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
							  data-labour-desc-dropdown
							>
							  <ul class="py-1 text-sm text-gray-700" data-labour-desc-options></ul>
							</div>
						  </div>
						</td>
                        <td class="px-3 py-2">
                            <div class="rich-notes-field w-56 bg-gray-50 border border-gray-300 rounded-lg p-2"
                              contenteditable="true" placeholder="Notes"
                              style="min-height:2rem;cursor:text;"></div>
                            <input type="hidden" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][notes]">
                        </td>
                        <td class="px-3 py-2">
                            <input type="number" step="any" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][sell_price]"
                                class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2"
                                placeholder="0.00">
                            <input type="hidden" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][cost_price]" class="labour-cost-price-input" value="0">
                            <input type="hidden" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][cost_total]" class="labour-cost-total-input" value="0">
                        </td>
                        <td class="px-3 py-2">
  <input type="number" step="any"
    class="labour-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
    value="0.00" placeholder="0.00" title="Enter total to back-calculate sell price">
  <input type="hidden" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][line_total]" class="labour-line-total-input" value="0">
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-1">
    <button type="button"
      class="js-move-row-up w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↑</button>
    <button type="button"
      class="js-move-row-down w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50">↓</button>
  </div>
</td>

<td class="px-3 py-2">
  <div class="flex items-center gap-2">
    <button type="button"
      class="js-toggle-item-notes w-8 h-8 border border-gray-300 rounded-lg hover:bg-gray-50 inline-flex items-center justify-center"
      title="Notes">
      <svg class="item-notes-icon w-4 h-4" style="color: #9ca3af;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
    </button>
    <button type="button"
	  class="js-copy-line-item text-blue-700 hover:underline"
	  data-section="labour">
	  Copy
	</button>

    <button type="button" class="delete-labour-row text-red-600 hover:underline">
      Delete
    </button>
  </div>
</td>
                    </tr>
                    <tr class="item-notes-row hidden">
                      <td colspan="15" class="px-3 py-2 bg-amber-50 border-t border-gray-100">
                        <div class="grid grid-cols-2 gap-4 py-2">
                          <div>
                            <p class="text-xs font-semibold text-gray-600 mb-1">Sale Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
                            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
                              contenteditable="true" placeholder="Customer-facing notes..."
                              style="min-height:3rem;cursor:text;"></div>
                            <input type="hidden" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][customer_notes]">
                          </div>
                          <div>
                            <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
                            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
                              contenteditable="true" placeholder="Internal staff notes..."
                              style="min-height:3rem;cursor:text;"></div>
                            <input type="hidden" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][internal_notes]">
                          </div>
                        </div>
                      </td>
                    </tr>
                </template>
            </div>

            {{-- Room Summary --}}
            <div class="border-t pt-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                        <p class="room-material-label text-xs text-gray-500">Room 1 Material Total</p>
                        <p class="room-material-value text-lg font-semibold text-gray-900">$0.00</p>
                    </div>
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                        <p class="room-freight-label text-xs text-gray-500">Room 1 Freight Total</p>
                        <p class="room-freight-value text-lg font-semibold text-gray-900">$0.00</p>
                    </div>
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                        <p class="room-labour-label text-xs text-gray-500">Room 1 Labour Total</p>
                        <p class="room-labour-value text-lg font-semibold text-gray-900">$0.00</p>
                    </div>
                    <div class="bg-white border border-gray-200 rounded-lg p-4">
                        <p class="room-total-label text-xs text-gray-500">Room 1 Total</p>
                        <p class="room-total-value text-lg font-bold text-gray-900">$0.00</p>
                    </div>
                </div>
            </div>

        </div>
    </div>

</template>

{{-- Add Room Button --}}
<div class="flex justify-start">
    <button id="add-room-btn" type="button"
        class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
        + Add Room
</button>
</div>

  </div>
</div>
		
{{-- Back to normal width --}}
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 estimate-normal-container">
                {{-- Sale Summary --}}
      <div class="mt-8 bg-white border border-gray-200 rounded-lg shadow-sm p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-lg font-semibold text-gray-900">Sale Summary</h2>

<button
  id="select-tax-group-btn"
  type="button"
  data-modal-target="tax-group-modal"
  data-modal-toggle="tax-group-modal"
  class="inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
  Select Tax Group
</button>
						{{-- Tax Group Modal --}}
<div id="tax-group-modal" tabindex="-1" aria-hidden="true"
  class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
  <div class="relative w-full max-w-lg bg-white rounded-lg shadow">

    {{-- Header --}}
    <div class="flex items-center justify-between p-4 border-b rounded-t">
      <h3 class="text-lg font-semibold text-gray-900">Select Tax Group</h3>
      <button type="button"
        class="text-gray-400 hover:text-gray-900 rounded-lg text-sm w-8 h-8 inline-flex items-center justify-center"
        data-modal-hide="tax-group-modal">
        ✕
      </button>
    </div>

    {{-- Body --}}
    <div class="p-4 space-y-2 max-h-[60vh] overflow-auto">
      @foreach($taxGroups as $group)
        <button type="button"
          class="w-full text-left px-3 py-2 rounded-lg border border-gray-200 hover:bg-gray-50"
          data-tax-group-id="{{ $group->id }}"
          data-tax-group-name="{{ $group->name }}"
          data-modal-hide="tax-group-modal">
          <div class="font-medium text-gray-900">{{ $group->name }}</div>
        </button>
      @endforeach
    </div>

    {{-- Footer --}}
    <div class="flex justify-end gap-2 p-4 border-t rounded-b">
      <button type="button"
        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
        data-modal-hide="tax-group-modal">
        Cancel
      </button>
    </div>

  </div>
</div>
                    </div>

                    <div class="flex items-center justify-between border-b pb-2">
    <span class="text-sm text-gray-700">Subtotal (Materials)</span>
    <span class="estimate-materials-value text-sm font-semibold text-gray-900">$0.00</span>
</div>

<div class="flex items-center justify-between border-b pb-2">
    <span class="text-sm text-gray-700">Subtotal (Labour)</span>
    <span class="estimate-labour-value text-sm font-semibold text-gray-900">$0.00</span>
</div>

<div class="flex items-center justify-between border-b pb-2">
    <span class="text-sm text-gray-700">Total Freight / Trip</span>
    <span class="estimate-freight-value text-sm font-semibold text-gray-900">$0.00</span>
</div>

<div class="flex items-center justify-between border-b pb-2">
    <span class="text-sm text-gray-700">Pre-tax Total</span>
    <span class="estimate-pretax-value text-sm font-semibold text-gray-900">$0.00</span>
</div>

{{-- Tax (click to expand breakdown) --}}
<div class="border-b pb-2">
  <button
    type="button"
    class="w-full flex items-center justify-between text-sm text-gray-700 hover:text-gray-900"
    id="js-tax-toggle"
    aria-expanded="false"
    aria-controls="js-tax-breakdown"
  >
    @php
        $selectedTaxGroupId = old('tax_group_id', $sale->tax_group_id ?? $defaultTaxGroupId ?? null);
        $selectedTaxGroup = $taxGroups->firstWhere('id', $selectedTaxGroupId);
        $taxLabelName = $selectedTaxGroup->name ?? 'G';
    @endphp
    <span class="estimate-tax-label text-sm text-gray-700">Tax ({{ $taxLabelName }})</span>

    <span class="flex items-center gap-2">
      <span class="estimate-tax-value text-sm font-semibold text-gray-900">$0.00</span>

      <svg class="w-4 h-4 transition-transform" id="js-tax-caret" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
      </svg>
    </span>
  </button>

  <div id="js-tax-breakdown" class="hidden mt-2 pl-2">
    <div class="text-xs text-gray-500 mb-1">Tax breakdown</div>

    {{-- JS will inject rows here --}}
    <div id="js-tax-breakdown-rows" class="space-y-1 text-sm text-gray-700"></div>
  </div>
</div>

<div class="flex items-center justify-between pt-2">
    <span class="text-base font-semibold text-gray-900">Grand Total</span>
    <span class="estimate-grand-total-value text-base font-bold text-gray-900">$0.00</span>
</div>

@php
    $depositTotal         = $sale->deposits->sum('amount');
    $invoicePaymentsTotal = $sale->invoices
        ->whereNotIn('status', ['voided'])
        ->flatMap->payments
        ->sum('amount');
    $appliedDepositIds    = $sale->invoices
        ->whereNotIn('status', ['voided'])
        ->flatMap->payments
        ->whereNotNull('sale_payment_id')
        ->pluck('sale_payment_id')
        ->all();
    $unappliedDepositTotal = $sale->deposits->whereNotIn('id', $appliedDepositIds)->sum('amount');
    $totalReceived         = $invoicePaymentsTotal + $unappliedDepositTotal;
@endphp
@if($depositTotal > 0)
<div class="flex items-center justify-between pt-2 border-t border-dashed border-gray-200 mt-2">
    <span class="text-sm text-gray-500">Deposits Received</span>
    <span class="text-sm font-semibold text-green-700">−${{ number_format($depositTotal, 2) }}</span>
</div>
<div class="flex items-center justify-between pt-1">
    <span class="text-sm font-semibold text-gray-700">Balance Owing</span>
    @if($sale->is_overpaid)
        <span id="summary-balance-owing"
              data-deposit-total="{{ $depositTotal }}"
              class="text-sm font-bold px-2 py-0.5 rounded-full bg-red-100 text-red-700">
            Overpaid by ${{ number_format(abs($sale->balance_due), 2) }}
        </span>
    @else
        <span id="summary-balance-owing"
              data-deposit-total="{{ $depositTotal }}"
              class="text-sm font-bold text-gray-900">
            ${{ number_format(max(0, ($sale->grand_total ?? 0) - $depositTotal), 2) }}
        </span>
    @endif
</div>
@endif
@if($totalReceived > 0)
<div class="flex items-center justify-between pt-2 border-t border-dashed border-gray-200 mt-2">
    <span class="text-sm text-gray-500">Payments Received</span>
    <span class="text-sm font-semibold text-green-700">−${{ number_format($totalReceived, 2) }}</span>
</div>
<div class="flex items-center justify-between pt-1">
    <span class="text-sm font-semibold text-gray-700">Balance Remaining</span>
    <span id="summary-balance-remaining"
          data-total-received="{{ $totalReceived }}"
          class="text-sm font-bold text-gray-900">
        ${{ number_format(max(0, ($sale->grand_total ?? 0) - $totalReceived), 2) }}
    </span>
</div>
@endif

					<!-- Step 13: Hidden inputs for sale totals (used on save) -->
<input type="hidden" name="subtotal_materials" id="subtotal_materials_input" value="0">
<input type="hidden" name="subtotal_labour" id="subtotal_labour_input" value="0">
<input type="hidden" name="subtotal_freight" id="subtotal_freight_input" value="0">
<input type="hidden" name="pretax_total" id="pretax_total_input" value="0">
<input type="hidden" name="tax_amount" id="tax_amount_input" value="0">
<input type="hidden" name="grand_total" id="grand_total_input" value="0">
<input type="hidden" name="tax_group_id" id="tax_group_id_input" value="{{ old('tax_group_id', $sale->tax_group_id ?? $defaultTaxGroupId ?? '') }}">
<input type="hidden"
  name="tax_rate_percent"
  id="tax_rate_percent_input"
  value="{{ old('tax_rate_percent', number_format((float)($sale->tax_rate_percent ?? 0), 3, '.', '')) }}">

<div class="grid grid-cols-1 md:grid-cols-3 gap-4">

    {{-- Prepared by --}}
    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
        <p class="text-xs text-gray-500">Prepared by</p>
        <p class="text-sm font-semibold text-gray-900">
            {{ optional($sale->creator)->name ?? '—' }}
        </p>
    </div>

    {{-- Last edited by --}}
    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
        <p class="text-xs text-gray-500">Last edited by</p>
        <p class="text-sm font-semibold text-gray-900">
            {{ optional($sale->updater)->name ?? '—' }}
        </p>
    </div>

    {{-- Status --}}
<div class="bg-gray-50 border border-gray-200 rounded-lg p-4 space-y-2">
    <label class="block text-xs text-gray-500">Status</label>

    @php
        $currentStatus = old('status', $sale->status);

        $statusColors = [
            'open'                => 'bg-gray-200 text-gray-800',
            'sent'                => 'bg-sky-200 text-sky-800',
            'approved'            => 'bg-green-200 text-green-800',
            'scheduled'           => 'bg-blue-200 text-blue-800',
            'in_progress'         => 'bg-indigo-200 text-indigo-800',
            'on_hold'             => 'bg-yellow-200 text-yellow-800',
            'completed'           => 'bg-emerald-200 text-emerald-800',
            'partially_invoiced'  => 'bg-orange-200 text-orange-800',
            'invoiced'            => 'bg-purple-200 text-purple-800',
            'cancelled'           => 'bg-red-200 text-red-800',
        ];

        $statusLabels = [
            'open'                => 'Open',
            'sent'                => 'Sent',
            'approved'            => 'Approved',
            'scheduled'           => 'Scheduled',
            'in_progress'         => 'In Progress',
            'on_hold'             => 'On Hold',
            'completed'           => 'Completed',
            'partially_invoiced'  => 'Partially Invoiced',
            'invoiced'            => 'Invoiced',
            'cancelled'           => 'Cancelled',
        ];
    @endphp

    <div class="flex items-center gap-2">
        <select name="status"
          class="bg-white border border-gray-300 text-gray-900 text-sm rounded-lg p-2.5">
            @foreach($statusLabels as $value => $label)
                <option value="{{ $value }}" @selected($currentStatus === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>

        <span id="status-badge"
          class="px-3 py-1 rounded-full text-xs font-semibold {{ $statusColors[$currentStatus] ?? 'bg-gray-200 text-gray-800' }}">
            {{ $statusLabels[$currentStatus] ?? ucfirst($currentStatus) }}
        </span>
    </div>
</div>

</div>

                  <p class="text-xs text-gray-500">
                      Totals are display-only. Tax will recalculate after selecting a tax group (later).
                  </p>
                            <p class="text-xs text-gray-500"></p>
		      {{-- Bottom Action Bar --}}
    <div class="mt-10 border-t pt-6">
        <div class="flex items-center justify-between max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="text-sm text-gray-600">
              
            </div>

            <div class="flex items-center gap-3">
                <button type="button"
                    class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                    Cancel
                </button>

                <button type="submit"
				  class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800 focus:outline-none focus:ring-4 						focus:ring-blue-300">
				  Save Sale
				</button>
            </div>
        </div>
    </div>
              </div>
                    </div>
                </div>

            </div>

        </div>
    </div>


</div>




<div id="copy-line-item-modal" tabindex="-1" aria-hidden="true"
  class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
  <div class="relative w-full max-w-lg bg-white rounded-lg shadow">
    <div class="flex items-center justify-between p-4 border-b rounded-t">
      <h3 class="text-lg font-semibold text-gray-900">Copy line item</h3>
      <button type="button"
        class="text-gray-400 hover:text-gray-900 rounded-lg text-sm w-8 h-8 inline-flex items-center justify-center"
        data-modal-hide="copy-line-item-modal">✕</button>
    </div>

    <div class="p-4 space-y-4">
      <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Copy to room</label>
        <select id="copy-target-room"
          class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg block w-full p-2.5"></select>
      </div>

      <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Copy to section</label>
        <select id="copy-target-section"
          class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg block w-full p-2.5">
          <option value="materials">Materials</option>
          <option value="freight">Freight</option>
          <option value="labour">Labour</option>
        </select>
        <p class="text-xs text-gray-500 mt-1">Defaults to the same section you copied from.</p>
      </div>
    </div>

    <div class="flex justify-end gap-2 p-4 border-t rounded-b">
      <button type="button"
        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
        data-modal-hide="copy-line-item-modal">Cancel</button>

      <button type="button" id="confirm-copy-line-item"
        class="px-4 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800">
        Copy
      </button>
    </div>
  </div>
</div>

</form>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 py-6">

{{-- Deposits --}}
{{-- Deposits Card --}}
<div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700">
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <h3 class="font-semibold text-gray-900 dark:text-white">Deposits</h3>
                @php $totalDeposits = $sale->deposits->sum('amount'); @endphp
                @if($totalDeposits > 0)
                    <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300">
                        ${{ number_format($totalDeposits, 2) }} received
                    </span>
                @endif
            </div>
            @can('edit estimates')
                <button type="button" onclick="document.getElementById('add-deposit-modal').classList.remove('hidden')"
                    class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">+ Add Deposit</button>
            @endcan
        </div>

        @if($sale->deposits->isEmpty())
            <div class="px-6 py-6 text-sm text-gray-400 dark:text-gray-500">No deposits recorded yet.</div>
        @else
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs uppercase text-gray-500 bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                        <th class="px-5 py-2 text-left">Date</th>
                        <th class="px-5 py-2 text-left">Payer</th>
                        <th class="px-5 py-2 text-left">Method</th>
                        <th class="px-5 py-2 text-left">Reference</th>
                        <th class="px-5 py-2 text-left">Notes</th>
                        <th class="px-5 py-2 text-left">Status</th>
                        <th class="px-5 py-2 text-right">Amount</th>
                        <th class="px-5 py-2 w-16"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach($sale->deposits as $deposit)
                        @php $appliedInvoice = $deposit->applied_invoice; @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                            <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $deposit->payment_date->format('M j, Y') }}</td>
                            <td class="px-5 py-3 text-gray-700 dark:text-gray-300">
                                {{ $deposit->payerCustomer?->company_name ?: $deposit->payerCustomer?->name ?: '—' }}
                                @if($deposit->payer_type)
                                    <span class="ml-1 text-xs text-gray-400">({{ $deposit->payer_label }})</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $deposit->method_label }}</td>
                            <td class="px-5 py-3 text-gray-500 dark:text-gray-400">{{ $deposit->reference_number ?: '—' }}</td>
                            <td class="px-5 py-3 text-gray-500 dark:text-gray-400">{{ $deposit->notes ?: '—' }}</td>
                            <td class="px-5 py-3">
                                @if($appliedInvoice)
                                    <span class="inline-flex items-center gap-1 text-xs font-medium px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300">
                                        Applied to
                                        <a href="{{ route('pages.sales.invoices.show', [$sale, $appliedInvoice]) }}"
                                           class="underline">{{ $appliedInvoice->invoice_number }}</a>
                                    </span>
                                @else
                                    <span class="inline-flex items-center text-xs font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-300">
                                        Pending
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-right font-semibold text-green-700 dark:text-green-400">${{ number_format((float)$deposit->amount, 2) }}</td>
                            <td class="px-5 py-3 text-right">
                                <div class="flex items-center justify-end gap-3">
                                    @role('admin')
                                        <a href="{{ route('admin.payments.deposits.show', $deposit) }}"
                                           class="text-xs text-blue-600 hover:underline">View</a>
                                    @endrole
                                    @if(! $appliedInvoice)
                                        @can('edit estimates')
                                            <form action="{{ route('pages.sales.deposits.destroy', [$sale, $deposit]) }}" method="POST"
                                                onsubmit="return confirm('Remove this deposit?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="text-xs text-red-500 hover:underline">Remove</button>
                                            </form>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="bg-gray-50 dark:bg-gray-700 text-sm font-semibold">
                        <td colspan="6" class="px-5 py-3 text-right text-gray-700 dark:text-gray-300">Total Deposits</td>
                        <td class="px-5 py-3 text-right text-green-700 dark:text-green-400">${{ number_format($totalDeposits, 2) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        @endif
    </div>


{{-- Payments Received --}}
@can('view invoices')
@php
    $allInvoicePayments = $sale->invoices
        ->whereNotIn('status', ['voided'])
        ->flatMap(fn($inv) => $inv->payments->map(fn($p) => ['payment' => $p, 'invoice' => $inv]))
        ->sortBy(fn($row) => $row['payment']->payment_date);
@endphp
@if($allInvoicePayments->isNotEmpty())
<div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700">
    <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center gap-3">
        <h3 class="font-semibold text-gray-900 dark:text-white">Payments Received</h3>
        <span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900 dark:text-green-300">
            ${{ number_format($allInvoicePayments->sum(fn($r) => $r['payment']->amount), 2) }} total
        </span>
    </div>
    <table class="w-full text-sm">
        <thead>
            <tr class="border-b border-gray-100 dark:border-gray-700 text-xs text-gray-500 dark:text-gray-400">
                <th class="px-5 py-3 text-left">Date</th>
                <th class="px-4 py-3 text-left">Invoice</th>
                <th class="px-4 py-3 text-left">Method</th>
                <th class="px-4 py-3 text-left">Reference #</th>
                <th class="px-4 py-3 text-left">Notes</th>
                <th class="px-4 py-3 text-right">Amount</th>
                @role('admin')
                    <th class="px-4 py-3 w-16"></th>
                @endrole
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
            @foreach($allInvoicePayments as $row)
            @php $p = $row['payment']; $inv = $row['invoice']; @endphp
            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $p->payment_date->format('M j, Y') }}</td>
                <td class="px-4 py-3">
                    <a href="{{ route('pages.sales.invoices.show', [$sale, $inv]) }}"
                       class="text-blue-600 hover:underline dark:text-blue-400">{{ $inv->invoice_number }}</a>
                </td>
                <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ $p->method_label }}</td>
                <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $p->reference_number ?: '—' }}</td>
                <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $p->notes ?: '—' }}</td>
                <td class="px-4 py-3 text-right font-semibold text-green-700 dark:text-green-400">${{ number_format((float)$p->amount, 2) }}</td>
                @role('admin')
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('admin.payments.show', $p) }}"
                           class="text-xs text-blue-600 hover:underline">View</a>
                    </td>
                @endrole
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="bg-gray-50 dark:bg-gray-700 text-sm font-semibold">
                <td colspan="5" class="px-5 py-3 text-right text-gray-600 dark:text-gray-300">Total Payments</td>
                <td class="px-4 py-3 text-right text-green-700 dark:text-green-400">${{ number_format($allInvoicePayments->sum(fn($r) => $r['payment']->amount), 2) }}</td>
                @role('admin')
                    <td></td>
                @endrole
            </tr>
        </tfoot>
    </table>
</div>
@endif
@endcan

{{-- Purchase Orders --}}
@can('view purchase orders')
<div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Purchase Orders</h2>
                <p class="text-xs text-gray-500 mt-0.5">POs raised against this sale.</p>
            </div>
            @can('create purchase orders')
            @if($sale->status === 'approved')
            <a href="{{ route('pages.sales.purchase-orders.create', $sale) }}"
               class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white bg-green-700 rounded-lg hover:bg-green-800">
                + Create PO
            </a>
            @else
            <span title="Sale must be approved before creating a PO"
                  class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-gray-400 bg-gray-100 rounded-lg cursor-not-allowed border border-gray-200">
                + Create PO
            </span>
            @endif
            @endcan
        </div>

        @if($sale->purchaseOrders->isEmpty())
            <div class="px-5 py-6 text-sm text-gray-400">No purchase orders yet.</div>
        @else
            @php
                $poStatusColors = [
                    'pending'   => 'bg-yellow-100 text-yellow-800',
                    'ordered'   => 'bg-blue-100 text-blue-800',
                    'received'  => 'bg-green-100 text-green-800',
                    'delivered' => 'bg-teal-700 text-white',
                    'cancelled' => 'bg-red-100 text-red-800',
                ];
            @endphp
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-700">
                    <thead class="text-xs text-gray-500 bg-gray-50 border-b border-gray-100 uppercase">
                        <tr>
                            <th class="px-5 py-3">PO Number</th>
                            <th class="px-5 py-3">Vendor</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3">Fulfillment</th>
                            <th class="px-5 py-3">Expected</th>
                            <th class="px-5 py-3">Total Cost</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($sale->purchaseOrders as $po)
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3 font-medium text-gray-900">{{ $po->po_number }}</td>
                                <td class="px-5 py-3">{{ $po->vendor->company_name }}</td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $poStatusColors[$po->status] ?? 'bg-gray-100 text-gray-800' }}">
                                        {{ $po->status_label }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-500">{{ $po->fulfillment_label }}</td>
                                <td class="px-5 py-3 text-gray-500">
                                    {{ $po->expected_delivery_date?->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="px-5 py-3 font-medium">${{ number_format($po->items->sum('cost_total'), 2) }}</td>
                                <td class="px-5 py-3">
                                    <a href="{{ route('pages.purchase-orders.show', $po) }}"
                                       class="text-sm font-medium text-blue-600 hover:underline">View</a>
                                    @can('edit purchase orders')
                                    &nbsp;·&nbsp;
                                    <a href="{{ route('pages.purchase-orders.edit', $po) }}"
                                       class="text-sm font-medium text-blue-600 hover:underline">Edit</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endcan

{{-- Work Orders --}}
@can('view work orders')
<div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Work Orders</h2>
                <p class="text-xs text-gray-500 mt-0.5">WOs raised against this sale.</p>
                @if($unscheduledLabourCount > 0)
                    <span class="mt-1.5 inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                        <svg class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/>
                        </svg>
                        {{ $unscheduledLabourCount }} labour {{ Str::plural('item', $unscheduledLabourCount) }} not fully scheduled
                    </span>
                @endif
            </div>
            @can('create work orders')
            <a href="{{ route('pages.sales.work-orders.create', $sale) }}"
               class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white bg-green-700 rounded-lg hover:bg-green-800">
                + Create WO
            </a>
            @endcan
        </div>

        @if($sale->workOrders->isEmpty())
            <div class="px-5 py-6 text-sm text-gray-400">No work orders yet.</div>
        @else
            @php
                $woStatusColors = [
                    'created'     => 'bg-gray-100 text-gray-700',
                    'scheduled'   => 'bg-blue-100 text-blue-800',
                    'in_progress' => 'bg-amber-100 text-amber-800',
                    'completed'   => 'bg-green-100 text-green-800',
                    'cancelled'   => 'bg-red-100 text-red-800',
                ];
            @endphp
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-700">
                    <thead class="text-xs text-gray-500 bg-gray-50 border-b border-gray-100 uppercase">
                        <tr>
                            <th class="px-5 py-3">WO Number</th>
                            <th class="px-5 py-3">Installer</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3">Scheduled</th>
                            <th class="px-5 py-3">Total Cost</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($sale->workOrders as $wo)
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3 font-medium text-gray-900">{{ $wo->wo_number }}</td>
                                <td class="px-5 py-3">{{ $wo->installer->company_name ?? '—' }}</td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $woStatusColors[$wo->status] ?? 'bg-gray-100 text-gray-700' }}">
                                        {{ $wo->status_label }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-500">
                                    {{ $wo->scheduled_date?->format('M j, Y') ?? '—' }}
                                    @if($wo->scheduled_time)
                                        <span class="text-gray-400"> {{ \Carbon\Carbon::parse($wo->scheduled_time)->format('g:i A') }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 font-medium">${{ number_format($wo->grand_total, 2) }}</td>
                                <td class="px-5 py-3">
                                    <a href="{{ route('pages.sales.work-orders.show', [$sale, $wo]) }}"
                                       class="text-sm font-medium text-blue-600 hover:underline">View</a>
                                    @can('edit work orders')
                                    &nbsp;·&nbsp;
                                    <a href="{{ route('pages.sales.work-orders.edit', [$sale, $wo]) }}"
                                       class="text-sm font-medium text-blue-600 hover:underline">Edit</a>
                                    @if($unscheduledLabourCount > 0 && !in_array($wo->status, ['cancelled', 'completed']))
                                    &nbsp;·&nbsp;
                                    <a href="{{ route('pages.sales.work-orders.edit', [$sale, $wo]) }}#add-items"
                                       class="text-sm font-medium text-amber-600 hover:underline">Add Items</a>
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endcan

{{-- Stage for Delivery / Pickup --}}
@can('edit work orders')
@if ($materialSaleItems->isNotEmpty())
<div x-data="{ showStageModal: false, fulfillmentType: 'delivery' }" class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">

        {{-- Header --}}
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Delivery / Pickup</h2>
                <p class="text-xs text-gray-500 mt-0.5">Stage material items for warehouse fulfilment.</p>
            </div>
            @if ($stageableMaterialItems->isNotEmpty())
                <button @click="showStageModal = true"
                        class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white rounded-lg"
                        style="background:#ea580c">
                    Stage for Delivery / Pickup
                </button>
            @endif
        </div>

        {{-- Active pick tickets (direct and work-order-linked) --}}
        @php
            $ptColors = [
                'staged'              => '#ea580c',
                'pending'             => '#6b7280',
                'ready'               => '#2563eb',
                'picked'              => '#7c3aed',
                'partially_delivered' => '#ca8a04',
            ];
        @endphp
        @forelse ($activePickTickets as $pt)
            @php
                $ptColor = $ptColors[$pt->status] ?? '#6b7280';
                $ftLabel = $pt->fulfillment_type_label ?? null;
            @endphp
            <div class="px-5 py-4 flex items-center justify-between gap-4 {{ $loop->first ? '' : 'border-t border-gray-100' }}">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold text-white"
                              style="background:{{ $ptColor }}">
                            {{ $pt->status_label }}
                        </span>
                        <span class="text-sm text-gray-700 font-medium">{{ $pt->pt_number }}</span>
                        @if ($ftLabel)
                            <span class="text-sm text-gray-500">· {{ $ftLabel }}</span>
                        @endif
                        @if ($pt->workOrder)
                            <span class="text-sm text-gray-500">· Work order {{ $pt->workOrder->wo_number }}</span>
                        @endif
                        @if ($pt->staging_notes)
                            <span class="text-sm text-gray-400 italic">· {{ $pt->staging_notes }}</span>
                        @endif
                    </div>
                    @if ($pt->items->isNotEmpty())
                        <p class="mt-1 text-xs text-gray-500 truncate">
                            {{ $pt->items->map(fn ($i) => \Illuminate\Support\Str::limit($i->item_name, 45) . ' × ' . (float) $i->quantity)->implode(' · ') }}
                        </p>
                    @endif
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('pages.warehouse.pick-tickets.show', $pt) }}"
                       class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white bg-gray-700 rounded-lg hover:bg-gray-800">
                        View Pick Ticket
                    </a>
                    @if ($pt->status === 'staged')
                        <form method="POST"
                              action="{{ route('pages.warehouse.pick-tickets.unstage', $pt) }}"
                              onsubmit="return confirm('Unstage pick ticket {{ $pt->pt_number }}? Its items can then be re-staged.')">
                            @csrf
                            <button type="submit"
                                    class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700">
                                Unstage
                            </button>
                        </form>
                    @elseif (in_array($pt->status, ['pending', 'ready', 'picked']))
                        <form method="POST"
                              action="{{ route('pages.warehouse.pick-tickets.update-status', $pt) }}"
                              onsubmit="return confirm('Cancel pick ticket {{ $pt->pt_number }}? Its items can then be re-staged.')">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="action" value="cancel">
                            <button type="submit"
                                    class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700">
                                Cancel PT
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="px-5 py-4 text-sm text-gray-400">No active pick ticket. Use the button above to stage items.</div>
        @endforelse

        {{-- Stage Modal --}}
        <div x-show="showStageModal" x-cloak
             class="fixed inset-0 z-50 flex items-center justify-center"
             style="background:rgba(0,0,0,0.5)">
            <div @click.outside="showStageModal = false"
                 class="bg-white rounded-xl shadow-2xl w-full max-w-lg mx-4 overflow-hidden">

                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-900">Stage for Delivery / Pickup</h3>
                    <button @click="showStageModal = false" class="text-gray-400 hover:text-gray-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <form method="POST" action="{{ route('pages.sales.stage-pick-ticket', $sale) }}">
                    @csrf
                    <div class="px-6 py-5 space-y-5">

                        {{-- Fulfillment Type --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Fulfillment Type</label>
                            <div class="flex gap-4">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="fulfillment_type" value="delivery"
                                           x-model="fulfillmentType"
                                           class="text-orange-600 focus:ring-orange-500">
                                    <span class="text-sm text-gray-700">Delivery</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="fulfillment_type" value="pickup"
                                           x-model="fulfillmentType"
                                           class="text-orange-600 focus:ring-orange-500">
                                    <span class="text-sm text-gray-700">Pickup</span>
                                </label>
                            </div>
                        </div>

                        {{-- Delivery Date/Time (delivery only) --}}
                        <div x-show="fulfillmentType === 'delivery'" x-cloak>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Scheduled Delivery</label>
                            <div class="flex gap-3">
                                <div class="flex-1">
                                    <input type="date" name="delivery_date"
                                           :disabled="fulfillmentType !== 'delivery'"
                                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
                                </div>
                                <div class="w-32">
                                    <input type="time" name="delivery_time" value="09:00"
                                           :disabled="fulfillmentType !== 'delivery'"
                                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
                                </div>
                            </div>
                            <p class="mt-1 text-xs text-gray-400">Syncs to the RM Warehouse calendar.</p>
                        </div>

                        {{-- SMS Customer (delivery only, when phone available) --}}
                        @php $customerPhone = $sale->job_mobile ?: $sale->job_phone; @endphp
                        @if ($customerPhone)
                        <div x-show="fulfillmentType === 'delivery'" x-cloak>
                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="checkbox" name="sms_customer" value="1"
                                       class="mt-0.5 text-orange-600 focus:ring-orange-500 rounded">
                                <div>
                                    <span class="text-sm font-medium text-gray-700">Notify customer by SMS</span>
                                    <p class="text-xs text-gray-400 mt-0.5">Will send to {{ $customerPhone }}{{ $sale->job_mobile ? ' (mobile)' : '' }}.</p>
                                </div>
                            </label>
                        </div>
                        @endif

                        {{-- Item Selection --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Items to Stage</label>
                            <div class="border border-gray-200 rounded-lg divide-y divide-gray-100 max-h-60 overflow-y-auto">
                                @foreach ($stageableMaterialItems as $item)
                                    @php
                                        $itemLabel = implode(' — ', array_filter([
                                            $item->product_type,
                                            $item->manufacturer,
                                            $item->style,
                                            $item->color_item_number,
                                        ])) ?: 'Material';
                                        $roomName = $item->room?->name ?? '—';
                                    @endphp
                                    <label class="flex items-start gap-3 px-4 py-3 hover:bg-gray-50 cursor-pointer">
                                        <input type="checkbox" name="sale_item_ids[]" value="{{ $item->id }}" checked
                                               class="mt-0.5 text-orange-600 focus:ring-orange-500 rounded">
                                        <div class="min-w-0">
                                            <div class="text-sm font-medium text-gray-800">{{ $itemLabel }}</div>
                                            <div class="text-xs text-gray-500">{{ $roomName }} · {{ $item->quantity }} {{ $item->unit }}</div>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Staging Notes --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Warehouse Notes <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <textarea name="staging_notes" rows="2"
                                      class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500"
                                      placeholder="e.g. Call customer before delivery, handle with care…"></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 px-6 py-4 border-t border-gray-200 bg-gray-50">
                        <button type="button" @click="showStageModal = false"
                                class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit"
                                class="px-4 py-2 text-sm font-medium text-white rounded-lg"
                                style="background:#ea580c">
                            Stage Items
                        </button>
                    </div>
                </form>
            </div>
        </div>

</div>
@endif
@endcan

</div>{{-- /bottom cards wrapper --}}

{{-- Add Deposit Modal --}}
<div id="add-deposit-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-lg">
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">Record Deposit</h2>
            <button type="button" onclick="document.getElementById('add-deposit-modal').classList.add('hidden')"
                class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <form action="{{ route('pages.sales.deposits.store', $sale) }}" method="POST">
            @csrf
            <div class="px-6 py-5 space-y-4">
                @if($depositPayerOptions->isNotEmpty())
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Paid by</label>
                        <select name="payer_type" class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                            onchange="updatePayerCustomer(this)">
                            <option value="">— Select payer —</option>
                            @foreach($depositPayerOptions as $opt)
                                <option value="{{ $opt['type'] }}" data-customer-id="{{ $opt['customer']->id }}">
                                    {{ $opt['customer']->company_name ?: $opt['customer']->name ?: '(unnamed)' }}
                                    @if(count($depositPayerOptions) > 1)
                                        — {{ $opt['type'] === 'parent' ? 'Parent' : 'Job Site' }}
                                    @endif
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="payer_customer_id" id="payer_customer_id_input">
                    </div>
                @endif
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Amount <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500">$</span>
                            <input type="text" inputmode="decimal" name="amount" required
                                class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg pl-7 pr-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                placeholder="0.00"
                                onblur="if(this.value!==''&&!isNaN(parseFloat(this.value)))this.value=parseFloat(this.value).toFixed(2)">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Date <span class="text-red-500">*</span></label>
                        <input type="date" name="payment_date" required value="{{ date('Y-m-d') }}"
                            class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Method <span class="text-red-500">*</span></label>
                        <select name="payment_method" required
                            class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                            @foreach($depositPaymentMethods as $key => $label)
                                <option value="{{ $key }}" {{ $key === 'e-transfer' ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reference #</label>
                        <input type="text" name="reference_number" maxlength="100"
                            class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                            placeholder="Cheque #, transaction ID…">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Notes</label>
                    <input type="text" name="notes" maxlength="500"
                        class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                        placeholder="Optional note…">
                </div>
                <p class="text-xs text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/30 rounded-lg px-3 py-2">
                    This deposit will automatically be applied as a payment when the next invoice is created for this sale.
                </p>
            </div>
            <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex justify-between">
                <button type="button" onclick="document.getElementById('add-deposit-modal').classList.add('hidden')"
                    class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600">
                    Cancel
                </button>
                <button type="submit"
                    class="px-5 py-2 text-sm font-medium text-white bg-green-600 hover:bg-green-700 rounded-lg">
                    Record Deposit
                </button>
            </div>
        </form>
    </div>
</div>
<script>
function updatePayerCustomer(select) {
    const opt = select.options[select.selectedIndex];
    document.getElementById('payer_customer_id_input').value = opt.dataset.customerId || '';
}
</script>

<script>
  // Neutral (shared) endpoints for both Estimates + Sales
  window.FM_CATALOG_PRODUCT_TYPES_URL = "{{ route('pages.estimates.api.product-types') }}";
  window.FM_CATALOG_MANUFACTURERS_URL = "{{ route('pages.estimates.api.manufacturers') }}";
  window.FM_CATALOG_PRODUCT_STYLES_URL = "{{ route('pages.estimates.api.product-lines') }}";
  window.FM_CATALOG_FREIGHT_ITEMS_URL = "{{ route('pages.estimates.api.freight-items') }}";
  window.FM_CATALOG_LABOUR_TYPES_URL = "{{ route('pages.estimates.api.labour-types') }}";
  window.FM_TAX_GROUP_RATE_URL_TEMPLATE =
    "{{ route('estimates.api.tax-groups.rate', ['tax_group' => '__GROUP__']) }}";
</script>

<script>
// ── Order Qty column toggle ───────────────────────────────────────────────────
(function () {
    var STORAGE_KEY = 'fm_order_qty_visible';
    var visible = localStorage.getItem(STORAGE_KEY) === 'true'; // hidden by default

    function applyVisibility() {
        var display = visible ? '' : 'none';

        // Hide/show both <th> headers AND <td> cells together so columns stay aligned
        document.querySelectorAll('[data-order-qty-header]').forEach(function (th) {
            th.style.display = display;
        });
        document.querySelectorAll('[data-order-qty-cell]').forEach(function (td) {
            td.style.display = display;
        });

        // Update every toggle button label
        document.querySelectorAll('[data-order-qty-toggle]').forEach(function (btn) {
            if (visible) {
                btn.textContent = 'Hide Order Qty';
                btn.style.cssText = 'color:#6366f1; border-color:#a5b4fc; background:#eef2ff;';
            } else {
                btn.textContent = '+ Order Qty';
                btn.style.cssText = 'color:#6b7280; border-color:#d1d5db; background:#f9fafb;';
            }
        });
    }

    // Toggle on button click
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-order-qty-toggle]')) return;
        visible = !visible;
        localStorage.setItem(STORAGE_KEY, visible ? 'true' : 'false');
        applyVisibility();
    });

    // MutationObserver: apply state to newly added rows
    var observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (m) {
            m.addedNodes.forEach(function (node) {
                if (node.nodeType !== 1) return;
                var display = visible ? '' : 'none';
                node.querySelectorAll('[data-order-qty-cell]').forEach(function (td) {
                    td.style.display = display;
                });
            });
        });
    });
    observer.observe(document.body, { childList: true, subtree: true });

    applyVisibility();
}());

// ── Order Qty auto-sync: mirrors Qty unless manually edited ───────────────────
(function () {
    function getOrderQtyInput(qtyInput) {
        var td = qtyInput.closest('td');
        if (!td) return null;
        var nextTd = td.nextElementSibling;
        if (!nextTd) return null;
        return nextTd.querySelector('input[name*="[order_qty]"]');
    }

    // On page load: seed order_qty from qty wherever order_qty is blank
    document.querySelectorAll('input[name*="[quantity]"]').forEach(function (qtyInput) {
        var orderInput = getOrderQtyInput(qtyInput);
        if (!orderInput) return;
        if (orderInput.value === '' || orderInput.value === null) {
            orderInput.value = qtyInput.value;
            orderInput.dataset.synced = 'true';
        } else {
            orderInput.dataset.synced = 'false';
        }
    });

    // When qty changes: sync to order_qty if still synced
    document.addEventListener('input', function (e) {
        if (!e.target.matches('input[name*="[quantity]"]')) return;
        var orderInput = getOrderQtyInput(e.target);
        if (!orderInput) return;
        if (orderInput.dataset.synced !== 'false') {
            orderInput.value = e.target.value;
            orderInput.dataset.synced = 'true';
        }
    });

    // When order_qty is manually edited: stop syncing
    document.addEventListener('input', function (e) {
        if (!e.target.matches('input[name*="[order_qty]"]')) return;
        e.target.dataset.synced = 'false';
    });
}());
</script>

<script src="{{ versioned_asset('assets/js/rich-notes.js') }}" defer></script>
<script>
(function () {
  function hasContent(el) {
    const html = el.innerHTML.replace(/<br\s*\/?>/gi, '').trim();
    return html !== '' && el.textContent.trim() !== '';
  }

  function updateNotesIcon(notesRow) {
    const mainRow = notesRow.previousElementSibling;
    if (!mainRow) return;
    const icon = mainRow.querySelector('.item-notes-icon');
    if (!icon) return;
    const hasAnyContent = Array.from(notesRow.querySelectorAll('.rich-notes-field')).some(hasContent);
    icon.style.color = hasAnyContent ? '#2563eb' : '#9ca3af';
  }

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('.js-toggle-item-notes');
    if (!btn) return;
    const mainRow = btn.closest('tr');
    if (!mainRow) return;
    const notesRow = mainRow.nextElementSibling;
    if (!notesRow || !notesRow.classList.contains('item-notes-row')) return;
    notesRow.classList.toggle('hidden');
    if (!notesRow.classList.contains('hidden') && window.initRichNotesIn) {
      window.initRichNotesIn(notesRow);
    }
  });

  document.addEventListener('input', function (e) {
    const field = e.target.closest && e.target.closest('.item-notes-row .rich-notes-field');
    if (!field) return;
    const notesRow = field.closest('.item-notes-row');
    if (notesRow) updateNotesIcon(notesRow);
  });

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.item-notes-row').forEach(updateNotesIcon);
  });
}());
</script>
<script src="{{ versioned_asset('assets/js/sales/sale.js') }}" defer></script>
<script src="{{ versioned_asset('assets/js/sales/sale_edit.js') }}" defer></script>
<script src="{{ versioned_asset('assets/js/sales/dropdown_pin.js') }}" defer></script>
<script src="{{ versioned_asset('assets/js/sales/wide_mode_toggle.js') }}" defer></script>

{{-- Send Email Modal --}}
@php
    $homeownerEmail = $sale->job_email ?: ($sale->sourceEstimate?->homeowner_email ?? '');
@endphp
<div x-data="{
        open: false,
        toEmail: '{{ $homeownerEmail }}',
        customTo: '',
        selected: '{{ $homeownerEmail ? 'jobsite' : 'custom' }}',
        pdfFormat: 'detailed',
        get finalTo() { return this.selected === 'custom' ? this.customTo : this.toEmail; },
        select(val, email) { this.selected = val; this.toEmail = email; }
     }"
     @open-send-email-modal.window="open = true"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center p-4"
     style="background: rgba(0,0,0,0.5)">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl" @click.outside="open = false">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h5 class="text-base font-semibold text-gray-800">Send Sale Email</h5>
            <button type="button" @click="open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('pages.sales.send-email', $sale) }}" enctype="multipart/form-data">
            @csrf
            <div class="px-6 py-5 space-y-4 max-h-[70vh] overflow-y-auto">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">To</label>

                    {{-- Recipient quick-select buttons --}}
                    <div class="flex flex-wrap gap-2 mb-2">
                        @if ($homeownerEmail)
                            <button type="button"
                                    @click="select('jobsite', '{{ $homeownerEmail }}')"
                                    :class="selected === 'jobsite' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                Job Site — {{ $homeownerEmail }}
                            </button>
                        @endif

                        @if (!empty($pmEmail))
                            <button type="button"
                                    @click="select('pm', '{{ $pmEmail }}')"
                                    :class="selected === 'pm' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                PM — {{ $pmEmail }}
                            </button>
                        @endif

                        <button type="button"
                                @click="select('custom', ''); $nextTick(() => $refs.customToInput.focus())"
                                :class="selected === 'custom' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                            Custom
                        </button>
                    </div>

                    {{-- Display selected email or custom input --}}
                    <template x-if="selected !== 'custom'">
                        <div class="w-full bg-gray-100 border border-gray-200 rounded-lg p-2.5 text-sm text-gray-700" x-text="toEmail"></div>
                    </template>
                    <template x-if="selected === 'custom'">
                        <input type="email" x-ref="customToInput" x-model="customTo"
                               placeholder="Enter email address"
                               class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm">
                    </template>

                    {{-- Hidden input that always submits the final value --}}
                    <input type="hidden" name="to" :value="finalTo">

                    @if (! $homeownerEmail && empty($pmEmail))
                        <p class="mt-1.5 text-xs text-yellow-700">No job site or PM email on this sale. Use Custom to enter a recipient.</p>
                    @endif
                </div>
                {{-- CC Addresses --}}
                <div x-data="{ ccEmails: [], ccInput: '' }">
                    <label class="block text-sm font-medium text-gray-700 mb-1">CC <span class="text-xs text-gray-400 font-normal">(optional)</span></label>
                    @if($customerContacts->isNotEmpty())
                    <div class="mb-2">
                        <p class="text-xs text-gray-500 mb-1.5">Quick-add from contacts:</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($customerContacts->filter(fn($c) => $c->email) as $contact)
                            <button type="button"
                                    @click="if(!ccEmails.includes('{{ $contact->email }}')) { ccEmails.push('{{ $contact->email }}') }"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-gray-100 text-gray-700 text-xs font-medium rounded-full border border-gray-300 hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 transition-colors">
                                {{ $contact->name }}@if($contact->title) <span class="text-gray-400">&middot; {{ $contact->title }}</span>@endif
                            </button>
                            @endforeach
                        </div>
                    </div>
                    @endif
                    <div class="flex flex-wrap gap-1.5 mb-2" x-show="ccEmails.length > 0">
                        <template x-for="(email, i) in ccEmails" :key="i">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 text-blue-700 text-xs font-medium rounded-full border border-blue-200">
                                <span x-text="email"></span>
                                <input type="hidden" name="cc[]" :value="email">
                                <button type="button" @click="ccEmails.splice(i, 1)" class="text-blue-400 hover:text-blue-600 leading-none ml-1">&times;</button>
                            </span>
                        </template>
                    </div>
                    <div class="flex gap-2">
                        <input type="email" x-model="ccInput"
                               @keydown.enter.prevent="if(ccInput.trim() && !ccEmails.includes(ccInput.trim())) { ccEmails.push(ccInput.trim()); ccInput = ''; }"
                               placeholder="cc@example.com"
                               class="flex-1 bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm">
                        <button type="button"
                                @click="if(ccInput.trim() && !ccEmails.includes(ccInput.trim())) { ccEmails.push(ccInput.trim()); ccInput = ''; }"
                                class="px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
                            Add
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Subject</label>
                    <input type="text" name="subject" value="{{ $emailSubject }}"
                           class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Message</label>
                    <textarea name="body" rows="10"
                              class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm font-mono">{{ $emailBody }}</textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">PDF Format</label>
                    <select name="pdf_format" x-model="pdfFormat"
                            class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm">
                        <option value="detailed">Detailed — full line-by-line pricing</option>
                        <option value="simple">Simple — descriptions only, grand total</option>
                        <option value="room_totals">Room Totals — descriptions with room subtotals</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Attachment</label>
                    <a :href="'{{ route('pages.sales.pdf', $sale) }}' + (pdfFormat !== 'detailed' ? '?format=' + pdfFormat : '')"
                       target="_blank"
                       class="inline-flex items-center gap-2 px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-700 hover:bg-gray-100 hover:border-gray-300 transition-colors">
                        <svg class="w-4 h-4 text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/>
                        </svg>
                        <span>Sale-{{ $sale->sale_number ?? $sale->id }}.pdf</span>
                        <span class="text-xs text-gray-400 ml-1">— click to preview</span>
                    </a>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Extra Attachment <span class="text-xs text-gray-400 font-normal">(optional)</span></label>
                    <input type="file" name="extra_attachment"
                           class="w-full text-sm text-gray-600 bg-gray-50 border border-gray-300 rounded-lg p-2 file:mr-3 file:py-1 file:px-3 file:text-xs file:font-medium file:border-0 file:bg-blue-50 file:text-blue-700 file:rounded hover:file:bg-blue-100">
                    <p class="mt-1 text-xs text-gray-400">Max 10 MB. Any file type.</p>
                </div>

                {{-- Read receipt --}}
                <div class="flex items-center gap-2 py-1">
                    <input type="checkbox" name="request_read_receipt" id="rr_sale_edit" value="1"
                           class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <label for="rr_sale_edit" class="text-sm text-gray-600 dark:text-gray-400 cursor-pointer">
                        Request read receipt
                        <span class="text-xs text-gray-400">(tracking pixel + Outlook read request)</span>
                    </label>
                </div>

                <p class="text-xs text-gray-400">
                    @if (auth()->user()->microsoftAccount?->mail_connected)
                        Sending from <strong>{{ auth()->user()->microsoftAccount->email }}</strong> via your personal MS365 account (Track 2).
                    @else
                        Sending from the shared mailbox via Track 1.
                    @endif
                </p>
            </div>
            <div class="flex items-center justify-between px-6 py-4 border-t border-gray-100">
                <button type="button" @click="open = false"
                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit"
                        class="px-5 py-2.5 text-sm font-medium text-white bg-purple-700 rounded-lg hover:bg-purple-800">
                    Send Sale Email
                </button>
            </div>
        </form>
    </div>
</div>
@include('components.modals.box-qty-modal')

<script>
document.addEventListener('click', function (e) {
    if (!e.target.classList.contains('js-apply-order-qty')) return;
    const row = e.target.closest('tr');
    if (!row) return;
    const orderQtyInput = row.querySelector('.js-order-qty-input');
    const qtyInput = row.querySelector('input[name$="[quantity]"]');
    if (!orderQtyInput || !qtyInput) return;
    const val = orderQtyInput.value.trim();
    if (!val) return;
    qtyInput.value = val;
    qtyInput.dispatchEvent(new Event('change', { bubbles: true }));
    qtyInput.dispatchEvent(new Event('input', { bubbles: true }));
});
</script>

<x-modals.sent-email-modal type="sale" :related-id="$sale->id" />
</x-admin-layout>