<x-admin-layout>

    <div class="py-6">
	<form method="POST" action="{{ route('pages.estimates.update', $estimate) }}">
	  @csrf
	  @method('PUT')

		<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 estimate-normal-container">

            {{-- Page Header --}}
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        Edit Estimate
                        @if($estimate->revision_label)
                            <span class="ml-2 text-lg font-semibold text-amber-600">{{ $estimate->revision_label }}</span>
                        @endif
                    </h1>
                    @php
                        $statusColors = [
                            'draft'    => 'bg-gray-100 text-gray-700',
                            'sent'     => 'bg-blue-100 text-blue-700',
                            'revised'  => 'bg-yellow-100 text-yellow-800',
                            'approved' => 'bg-green-100 text-green-700',
                            'rejected' => 'bg-red-100 text-red-700',
                        ];
                        $statusLabels = [
                            'draft'    => 'Draft',
                            'sent'     => 'Sent',
                            'revised'  => 'Revised',
                            'approved' => 'Approved',
                            'rejected' => 'Rejected',
                        ];
                        $statusClass = $statusColors[$estimate->status] ?? 'bg-gray-100 text-gray-700';
                        $statusLabel = $statusLabels[$estimate->status] ?? ucfirst($estimate->status);
                    @endphp
                    <p class="text-sm text-gray-600 mt-1">
                        Status:
                        @if($estimate->status === 'sent')
                            <button type="button"
                                    onclick="window.dispatchEvent(new Event('open-sent-email-modal'))"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusClass }} underline decoration-dotted underline-offset-2 cursor-pointer hover:opacity-80">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                                {{ $statusLabel }}
                            </button>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                        @endif
                    </p>
                    @if ($estimate->parentEstimate)
                        <p class="text-sm text-gray-500 mt-1">
                            Original estimate:
                            <a href="{{ route('pages.estimates.show', $estimate->parentEstimate) }}"
                               class="font-medium text-blue-600 hover:text-blue-800 hover:underline">
                                {{ $estimate->parentEstimate->estimate_number ?? ('#' . $estimate->parentEstimate->id) }}
                            </a>
                        </p>
                    @endif
                </div>
@if (session('success'))
    <div class="mb-4 p-4 text-green-800 bg-green-100 border border-green-200 rounded-lg rounded-lg">
        {{ session('success') }}
    </div>
@endif
@if (session('error'))
    <div class="mb-4 p-4 text-red-800 bg-red-50 border border-red-200 rounded-lg">
        {{ session('error') }}
    </div>
@endif
@if ($errors->any())
    <div class="mb-4 p-4 text-red-800 bg-red-50 border border-red-200 rounded-lg">
        @foreach ($errors->all() as $message)
            <div>{{ $message }}</div>
        @endforeach
    </div>
@endif

                @php
                    $isApprovedLocked = $estimate->status === 'approved';
                    $isAdmin          = auth()->user()?->hasRole('admin');
                    // Sent: the customer has it, so it's read-only unless an admin overrides
                    $adminOverride    = $estimate->isSentLocked() && $isAdmin && request()->boolean('override');
                    $isSentLocked     = $estimate->isSentLocked() && ! $adminOverride;
                    $isLocked         = $isApprovedLocked || $isSentLocked;
                @endphp
                <div class="flex items-center gap-2">

                    {{-- Convert to Sale: only if approved AND not already converted --}}
                    @if($isApprovedLocked && !$estimate->sale)
                        <button type="button"
                            class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700 focus:outline-none focus:ring-4 focus:ring-green-300"
                            onclick="if(confirm('Convert this approved estimate to a Sale? This will create a new Sale and copy rooms/items.')) document.getElementById('convert-to-sale-form').submit();">
                            Convert to Sale
                        </button>
                    @endif

                    {{-- Make Revision: only if approved --}}
                    @if($isLocked || $adminOverride)
                        {{-- The form itself is below the estimate form (forms can't be nested) --}}
                        <button type="button"
                            class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-amber-700 rounded-lg hover:bg-amber-800 focus:outline-none focus:ring-4 focus:ring-amber-300"
                            onclick="if(confirm('Create a new editable revision of this estimate?')) document.getElementById('make-revision-form').submit();">
                            Make Revision
                        </button>
                    @endif

                    {{-- Save: hidden when locked --}}
                    @if(!$isLocked)
                        <button type="submit"
                            class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                            Save Estimate
                        </button>
                    @endif

                    <a href="{{ route('pages.estimates.show', $estimate) }}"
                       class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                        ← View
                    </a>
<button type="button"
  onclick="window.dispatchEvent(new CustomEvent('open-send-email-modal'))"
  class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-purple-700 rounded-lg hover:bg-purple-800 focus:outline-none focus:ring-4 focus:ring-purple-300">
  Send Email
</button>
<div class="relative" x-data="{ pdfOpen: false }">
    <button type="button" @click="pdfOpen = !pdfOpen"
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
         @click.outside="pdfOpen = false"
         class="absolute left-0 mt-1 w-52 bg-white border border-gray-200 rounded-lg shadow-lg z-50 py-1">
        <a href="{{ route('pages.estimates.pdf', $estimate) }}" target="_blank"
           class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
            Detailed — full pricing
        </a>
        <a href="{{ route('pages.estimates.pdf', $estimate) }}?format=simple" target="_blank"
           class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
            Simple — descriptions only
        </a>
        <a href="{{ route('pages.estimates.pdf', $estimate) }}?format=room_totals" target="_blank"
           class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
            Room Totals — totals per room
        </a>
    </div>
</div>
<a href="{{ route('pages.estimates.export-excel', $estimate) }}"
   class="inline-flex items-center gap-1.5 px-5 py-2.5 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/>
    </svg>
    Export Excel
</a>
		<a href="{{ route('pages.estimates.profits.show', $estimate->id) }}"
  class="relative z-10 inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-gray-700 border border-gray-300 hover:bg-gray-50">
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

            {{-- Lock banners --}}
            @if($isSentLocked)
                <div class="mb-4 p-4 bg-blue-50 border border-blue-200 rounded-lg text-blue-900 text-sm">
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                        </svg>
                        <div class="flex-1">
                            <p>This estimate has been <strong>sent to the customer</strong>, so it's locked. To change it, use <strong>Make Revision</strong> to create an editable copy@if(! $isAdmin), or ask an admin@endif.</p>

                            <div class="mt-3 flex flex-wrap items-end gap-2">
                                <div>
                                    <label for="sent_customer_po" class="block text-xs font-medium text-blue-900 mb-1">Customer PO</label>
                                    <input type="text" id="sent_customer_po" name="customer_po" form="estimate-sent-status-form"
                                           value="{{ old('customer_po', $estimate->customer_po) }}" placeholder="Required to approve"
                                           class="bg-white border border-gray-300 text-gray-900 text-sm rounded-lg p-2" style="width:180px">
                                </div>
                                <button type="submit" name="status" value="approved" form="estimate-sent-status-form"
                                        onclick="var po = document.getElementById('sent_customer_po'); if (po.value.trim() === '') { alert('Enter the customer PO number to approve this estimate.'); po.focus(); return false; } return true;"
                                        class="px-4 py-2 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700">
                                    Mark Approved
                                </button>
                                <button type="submit" name="status" value="rejected" form="estimate-sent-status-form"
                                        onclick="return confirm('Mark this estimate as rejected?')"
                                        class="px-4 py-2 text-sm font-medium text-red-700 bg-white border border-red-300 rounded-lg hover:bg-red-50">
                                    Mark Rejected
                                </button>

                                @if($isAdmin)
                                    <a href="{{ route('pages.estimates.edit', ['estimate' => $estimate, 'override' => 1]) }}"
                                       onclick="return confirm('Override the lock and edit this sent estimate? The customer still has the version that was sent, so resend it after saving if they need the changes.')"
                                       class="ml-auto px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                                        Admin: override and edit
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            @if($adminOverride)
                <input type="hidden" name="admin_override" value="1">
                <div class="mb-4 flex items-center gap-3 p-4 border rounded-lg text-sm" style="background:#fff7ed;border-color:#fdba74;color:#9a3412">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                    </svg>
                    <span class="flex-1"><strong>Admin override:</strong> you're editing an estimate that was already sent. The customer still has the old version, so resend it after saving if they need the changes.</span>
                    <a href="{{ route('pages.estimates.edit', $estimate) }}" class="font-medium underline">Cancel override</a>
                </div>
            @endif

            @if($isApprovedLocked)
                <div class="mb-4 flex items-center gap-3 p-4 bg-amber-50 border border-amber-200 rounded-lg text-amber-800 text-sm">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                    </svg>
                    <span>This estimate is <strong>approved and locked</strong>. No changes can be saved. Use <strong>Make Revision</strong> to create an editable copy.</span>
                </div>
            @endif

            <fieldset {{ $isLocked ? 'disabled' : '' }} class="{{ $isLocked ? 'opacity-60 pointer-events-none' : '' }}">

            {{-- Estimate Header Card --}}
            <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg font-semibold text-gray-900">Customer & Job Information</h2>
                    @if (! $estimate->opportunity_id)
                        <button type="button"
                                onclick="window.dispatchEvent(new Event('open-link-opportunity-modal'))"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 010 5.656l-4 4a4 4 0 01-5.656-5.656l1.5-1.5M10.172 13.828a4 4 0 010-5.656l4-4a4 4 0 015.656 5.656l-1.5 1.5"/>
                            </svg>
                            Link to Opportunity
                        </button>
                    @else
                        <a href="{{ route('pages.opportunities.show', $estimate->opportunity_id) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-teal-700 bg-teal-50 border border-teal-200 rounded-lg hover:bg-teal-100">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 010 5.656l-4 4a4 4 0 01-5.656-5.656l1.5-1.5M10.172 13.828a4 4 0 010-5.656l4-4a4 4 0 015.656 5.656l-1.5 1.5"/>
                            </svg>
                            View Opportunity #{{ $estimate->opportunity_id }}
                        </a>
                    @endif
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

{{-- Left Column --}}
<div class="space-y-4">
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Parent Customer</label>
        <input type="text" name="parent_customer_name"
               value="{{ old('parent_customer_name', $estimate->customer_name) }}"
               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
               placeholder="Restoration Company Name">
    </div>

    <div id="customer-po-wrapper">
        <label class="block mb-1 text-sm font-medium text-gray-700">
            Customer PO #
            <span id="customer-po-badge" class="ml-1 hidden text-xs font-semibold text-amber-700 bg-amber-100 px-1.5 py-0.5 rounded">PO missing</span>
        </label>
        <input type="text" name="customer_po" id="customer_po"
               value="{{ old('customer_po', $estimate->customer_po) }}"
               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
               placeholder="Customer PO number">
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Project Manager (PM)</label>
        <input type="text" name="pm_name"
               value="{{ old('pm_name', $estimate->pm_name) }}"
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
                  @selected(old('salesperson_1_employee_id', $estimate->salesperson_1_employee_id) == $emp->id)>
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
                  @selected(old('salesperson_2_employee_id', $estimate->salesperson_2_employee_id) == $emp->id)>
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
                                        value="{{ old('job_number', $estimate->job_no) }}"
                                    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                    placeholder="e.g. 12345">
                            </div>

                            <div class="md:col-span-2">
                                <label class="block mb-1 text-sm font-medium text-gray-700">Job Name</label>
<input type="text" name="job_name"
    value="{{ old('job_name', $estimate->job_name) }}"
    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
    placeholder="e.g. Smith - Water Damage Repair">
                            </div>
                        </div>

                        <div>
                            <label class="block mb-1 text-sm font-medium text-gray-700">Estimate Number</label>
							<input type="text" name="estimate_number" value="{{ old('estimate_number', $estimate->estimate_number) }}"
								class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
								/>

							<p class="mt-1 text-xs text-gray-500">
								Automatically assigned when the estimate is saved.
							</p>
                        </div>

                        <div class="border-t pt-4">
                            <h3 class="text-sm font-semibold text-gray-900 mb-3">Homeowner</h3>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Name</label>
                                    <input type="text" name="homeowner_name"
  value="{{ old('homeowner_name', $estimate->homeowner_name ?? '') }}"
                                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                        placeholder="Homeowner Name">
                                </div>

                                <div>
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Phone</label>
                                    <input type="text" name="homeowner_phone"
                                            value="{{ old('homeowner_phone', $estimate->homeowner_phone ?? '') }}"
                                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                        placeholder="Phone Number">
                                </div>

                                <div>
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Mobile</label>
                                    <input type="text" name="homeowner_mobile"
                                            value="{{ old('homeowner_mobile', $estimate->homeowner_mobile ?? '') }}"
                                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                        placeholder="Mobile Number">
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Email</label>
                                    <input type="email" name="homeowner_email"
                                            value="{{ old('homeowner_email', $estimate->homeowner_email ?? '') }}"
                                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                        placeholder="email@example.com">
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block mb-1 text-sm font-medium text-gray-700">Job Address</label>
                                    <textarea name="job_address" rows="3"    class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" placeholder="Full job address">{{ old('job_address', $estimate->job_address) }}</textarea>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
</div> {{-- end max-w-7xl container --}}

{{-- Full-width Estimate Builder --}}
<div class="w-full">
  <div id="estimate-builder-padding" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 estimate-normal-container">
	
{{-- Rooms --}}
	@if(app()->environment('local'))
  <div class="px-4 sm:px-6 lg:px-8 xl:px-10 2xl:px-16">
    Rooms loaded: {{ $estimate->rooms?->count() ?? 0 }}
  </div>
@endif
	
<div id="rooms-container" class="mt-6 space-y-6">
  @foreach($estimate->rooms as $roomIndex => $room)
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
            class="duplicate-room inline-flex items-center justify-center px-3 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-300">
            Duplicate Room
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
        <div class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
          data-product-type-dropdown>
          <ul class="py-1 text-sm text-gray-700" data-product-type-options></ul>
        </div>
      </td>

      <td class="px-3 py-2">
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][quantity]"
          value="{{ old("rooms.$roomIndex.materials.$i.quantity", $item->quantity) }}"
          class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2">
      </td>

      <td class="px-3 py-2" data-order-qty-cell>
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][order_qty]"
          value="{{ old("rooms.$roomIndex.materials.$i.order_qty", $item->order_qty !== null ? $item->order_qty : '') }}"
          placeholder="—"
          class="w-24 border rounded-lg p-2"
          style="background-color:#eef2ff; border-color:#a5b4fc;">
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
          data-style-input
          data-product-line-id="{{ $item->product_line_id }}">
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][product_line_id]"
          value="{{ $item->product_line_id }}"
          class="js-product-line-id-input">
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
          data-color-input
          data-product-style-id="{{ $item->product_style_id }}"
          data-use-box-qty="{{ $item->productStyle?->use_box_qty ? '1' : '0' }}"
          data-units-per="{{ $item->productStyle?->units_per ?? '' }}">
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][{{ $i }}][product_style_id]"
          value="{{ $item->product_style_id }}"
          class="js-product-style-id-input">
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
      title="Internal Notes">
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
            <p class="text-xs font-semibold text-gray-600 mb-1">Estimate Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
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


        <div class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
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
          placeholder="—"
          class="w-24 border rounded-lg p-2"
          style="background-color:#eef2ff; border-color:#a5b4fc;">
      </td>

      <td class="px-3 py-2">
        <input type="text"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][unit]"
          class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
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
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][product_line_id]"
          class="js-product-line-id-input" />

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
        <input type="hidden"
          name="rooms[{{ $roomIndex }}][materials][__ITEM_INDEX__][product_style_id]"
          class="js-product-style-id-input" />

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
          value="0" placeholder="0.00" title="Enter total to back-calculate sell price">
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
      title="Internal Notes">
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
            <p class="text-xs font-semibold text-gray-600 mb-1">Estimate Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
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
      title="Internal Notes">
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
            <p class="text-xs font-semibold text-gray-600 mb-1">Estimate Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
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
    value="0" placeholder="0.00" title="Enter total to back-calculate sell price">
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
      title="Internal Notes">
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
            <p class="text-xs font-semibold text-gray-600 mb-1">Estimate Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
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
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][labour][{{ $i }}][quantity]"
          value="{{ old("rooms.$roomIndex.labour.$i.quantity", $qty) }}"
          class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2">
      </td>

      <td class="px-3 py-2" data-order-qty-cell>
        <input type="number" step="any"
          name="rooms[{{ $roomIndex }}][labour][{{ $i }}][order_qty]"
          value="{{ old("rooms.$roomIndex.labour.$i.order_qty", $item->order_qty !== null ? $item->order_qty : '') }}"
          placeholder="—"
          class="w-24 border rounded-lg p-2"
          style="background-color:#eef2ff; border-color:#a5b4fc;">
      </td>

      <td class="px-3 py-2">
  <input type="text"
    name="rooms[{{ $roomIndex }}][labour][{{ $i }}][unit]"
    value="{{ old("rooms.$roomIndex.labour.$i.unit", $item->unit ?? '') }}"
    class="w-14 bg-gray-50 border border-gray-300 rounded-lg p-2"
    data-labour-unit-input>

  <input type="hidden"
    name="rooms[{{ $roomIndex }}][labour][{{ $i }}][cost_price]"
    value="{{ old("rooms.$roomIndex.labour.$i.cost_price", number_format((float)($item->cost_price ?? 0), 2, '.', '')) }}"
    class="labour-cost-price-input">

  <input type="hidden"
    name="rooms[{{ $roomIndex }}][labour][{{ $i }}][cost_total]"
    value="{{ old("rooms.$roomIndex.labour.$i.cost_total", number_format((float)($item->cost_total ?? 0), 2, '.', '')) }}"
    class="labour-cost-total-input">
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
      title="Internal Notes">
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
            <p class="text-xs font-semibold text-gray-600 mb-1">Estimate Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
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
          placeholder="—"
          class="w-24 border rounded-lg p-2"
          style="background-color:#eef2ff; border-color:#a5b4fc;">
      </td>

      <td class="px-3 py-2">
        <input type="text"
          name="rooms[{{ $roomIndex }}][labour][__ITEM_INDEX__][unit]"
          class="w-24 bg-gray-50 border border-gray-300 rounded-lg p-2"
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
          value="0" placeholder="0.00" title="Enter total to back-calculate sell price">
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
      title="Internal Notes">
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
            <p class="text-xs font-semibold text-gray-600 mb-1">Estimate Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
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
        class="hidden absolute left-0 top-full z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-auto"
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

    <td class="px-3 py-2" data-order-qty-cell>
      <input type="number" step="any"
        name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][order_qty]"
        class="w-24 border rounded-lg p-2"
        placeholder="—"
        style="background-color:#eef2ff; border-color:#a5b4fc;">
    </td>

    <td class="px-3 py-2">
  <input type="text"
    name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][unit]"
    class="w-14 bg-gray-50 border border-gray-300 rounded-lg p-2"
    placeholder="Unit">

  <input type="hidden"
    name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][cost_price]"
    value="0.00"
    class="material-cost-price-input">

  <input type="hidden"
    name="rooms[__ROOM_INDEX__][materials][__ITEM_INDEX__][cost_total]"
    value="0.00"
    class="material-cost-total-input">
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
    </td>

    <td class="px-3 py-2">
      <input type="number" step="any"
        class="material-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
        value="0" placeholder="0.00" title="Enter total to back-calculate sell price">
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
          class="js-copy-line-item text-blue-700 hover:underline"
          data-section="materials">Copy</button>

        <button type="button"
          class="delete-material-row text-red-600 hover:underline">Delete</button>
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

  <input type="hidden"
    name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][cost_price]"
    value="0.00"
    class="freight-cost-price-input">

  <input type="hidden"
    name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][cost_total]"
    value="0.00"
    class="freight-cost-total-input">
</td>

    <td class="px-3 py-2">
      <input type="number" step="any" name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][sell_price]"
        class="w-28 bg-gray-50 border border-gray-300 rounded-lg p-2"
        placeholder="0.00">
    </td>

    <td class="px-3 py-2">
  <input type="number" step="any"
    class="freight-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
    value="0" placeholder="0.00" title="Enter total to back-calculate sell price">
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
      title="Internal Notes">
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
          <p class="text-xs font-semibold text-gray-600 mb-1">Estimate Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
          <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
            contenteditable="true" placeholder="Customer-facing notes..."
            style="min-height:3rem;cursor:text;"></div>
          <input type="hidden"
            name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][notes]">
        </div>
        <div>
          <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
          <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
            contenteditable="true" placeholder="Internal staff notes..."
            style="min-height:3rem;cursor:text;"></div>
          <input type="hidden"
            name="rooms[__ROOM_INDEX__][freight][__ITEM_INDEX__][internal_notes]">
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
                        <td class="px-3 py-2" data-order-qty-cell>
                            <input type="number" step="any"
                                name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][order_qty]"
                                class="w-24 border rounded-lg p-2"
                                placeholder="—"
                                style="background-color:#eef2ff; border-color:#a5b4fc;">
                        </td>
                        <td class="px-3 py-2">
    <input type="text" name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][unit]"
      class="w-14 bg-gray-50 border border-gray-300 rounded-lg p-2"
      placeholder="Unit"
      data-labour-unit-input>

    <input type="hidden"
      name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][cost_price]"
      value="0.00"
      class="labour-cost-price-input">

    <input type="hidden"
      name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][cost_total]"
      value="0.00"
      class="labour-cost-total-input">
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
                        </td>
                        <td class="px-3 py-2">
  <input type="number" step="any"
    class="labour-line-total js-total-input w-28 bg-gray-50 border border-gray-300 rounded-lg p-2 text-right"
    value="0" placeholder="0.00" title="Enter total to back-calculate sell price">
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
      title="Internal Notes">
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
                            <p class="text-xs font-semibold text-gray-600 mb-1">Estimate Notes <span class="font-normal text-gray-400">(customer-visible, prints in PDF)</span></p>
                            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
                              contenteditable="true" placeholder="Customer-facing notes..."
                              style="min-height:3rem;cursor:text;"></div>
                            <input type="hidden"
                              name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][customer_notes]">
                          </div>
                          <div>
                            <p class="text-xs font-semibold text-gray-600 mb-1">Internal Notes <span class="font-normal text-amber-600">(staff only — never printed)</span></p>
                            <div class="rich-notes-field w-full bg-white border border-gray-300 rounded-lg p-2"
                              contenteditable="true" placeholder="Internal staff notes..."
                              style="min-height:3rem;cursor:text;"></div>
                            <input type="hidden"
                              name="rooms[__ROOM_INDEX__][labour][__ITEM_INDEX__][internal_notes]">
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
                {{-- Estimate Summary --}}
      <div class="mt-8 bg-white border border-gray-200 rounded-lg shadow-sm p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-lg font-semibold text-gray-900">Estimate Summary</h2>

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

                    {{-- GPT hint: shown live when no labour/freight amounts exist --}}
                    <div id="fm-gpt-hint" class="hidden mb-3 flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">
                        <svg class="w-3.5 h-3.5 text-amber-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                        </svg>
                        No labour or freight — <strong class="ml-1">GPT (GST + PST) recommended</strong>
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
        $selectedTaxGroupId = old('tax_group_id', $estimate->tax_group_id ?? $defaultTaxGroupId ?? null);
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

					<!-- Step 13: Hidden inputs for estimate totals (used on save) -->
<input type="hidden" name="subtotal_materials" id="subtotal_materials_input" value="0">
<input type="hidden" name="subtotal_labour" id="subtotal_labour_input" value="0">
<input type="hidden" name="subtotal_freight" id="subtotal_freight_input" value="0">
<input type="hidden" name="pretax_total" id="pretax_total_input" value="0">
<input type="hidden" name="tax_amount" id="tax_amount_input" value="0">
<input type="hidden" name="grand_total" id="grand_total_input" value="0">
<input type="hidden" name="tax_group_id" id="tax_group_id_input" value="{{ old('tax_group_id', $estimate->tax_group_id ?? $defaultTaxGroupId ?? '') }}">
<input type="hidden"
  name="tax_rate_percent"
  id="tax_rate_percent_input"
  value="{{ old('tax_rate_percent', number_format((float)($estimate->tax_rate_percent ?? 0), 3, '.', '')) }}">

<div class="grid grid-cols-1 md:grid-cols-3 gap-4">

    {{-- Prepared by --}}
    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
        <p class="text-xs text-gray-500">Prepared by</p>
        <p class="text-sm font-semibold text-gray-900">
            {{ optional($estimate->creator)->name ?? '—' }}
        </p>
    </div>

    {{-- Last edited by --}}
    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
        <p class="text-xs text-gray-500">Last edited by</p>
        <p class="text-sm font-semibold text-gray-900">
            {{ optional($estimate->updater)->name ?? '—' }}
        </p>
    </div>

    {{-- Status --}}
<div class="bg-gray-50 border border-gray-200 rounded-lg p-4 space-y-2">
    <label class="block text-xs text-gray-500">Status</label>

    @php
        $currentStatus = old('status', $estimate->status);

        $statusColors = [
            'draft'    => 'bg-gray-200 text-gray-800',
            'sent'     => 'bg-blue-200 text-blue-800',
            'revised'  => 'bg-yellow-200 text-yellow-800',
            'approved' => 'bg-green-200 text-green-800',
            'rejected' => 'bg-red-200 text-red-800',
        ];
    @endphp

    <div class="flex items-center gap-2">
        <select name="status"
          class="bg-white border border-gray-300 text-gray-900 text-sm rounded-lg p-2.5">
            @foreach(array_keys($statusColors) as $s)
                <option value="{{ $s }}" @selected($currentStatus === $s)>
                    {{ ucfirst($s) }}
                </option>
            @endforeach
        </select>

        <span id="status-badge"
          class="px-3 py-1 rounded-full text-xs font-semibold {{ $statusColors[$currentStatus] ?? 'bg-gray-200 text-gray-800' }}">
            {{ ucfirst($currentStatus) }}
        </span>
    </div>
</div>

</div>

                  <p class="text-xs text-gray-500">
                      Totals are display-only. Tax will recalculate after selecting a tax group (later).
                  </p>
                            <p class="text-xs text-gray-500"></p>

                    {{-- Conditions --}}
                    @php
                        $selectedConditionId   = old('condition_id', $estimate->condition_id ?? $defaultConditionId);
                        $selectedConditionBody = old('condition_body', $estimate->condition_body
                            ?? $conditions->firstWhere('id', $selectedConditionId)?->body
                            ?? '');
                    @endphp
                    <script>
                        window._estimateConditions = @json($conditions->mapWithKeys(fn($c) => [$c->id => $c->body]));
                    </script>
                    <div class="mt-6 border-t pt-5"
                         x-data="{ preview: {{ Js::from($selectedConditionBody) }} }">
                        <label class="block mb-1 text-sm font-medium text-gray-700">
                            Conditions
                            <span class="ml-1 text-xs font-normal text-gray-400">(printed in PDF footer)</span>
                        </label>
                        <select name="condition_id"
                                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5"
                                @change="preview = window._estimateConditions[$event.target.value] ?? ''">
                            <option value="">— None —</option>
                            @foreach ($conditions as $condition)
                                <option value="{{ $condition->id }}"
                                    @selected($selectedConditionId == $condition->id)>
                                    {{ $condition->title }}
                                </option>
                            @endforeach
                        </select>

                        <div x-show="preview" style="display:{{ $selectedConditionBody ? 'block' : 'none' }}"
                             class="mt-3">
                            <label class="block mb-1 text-xs font-medium text-gray-500">Condition text <span class="font-normal">(editable — changes apply to this estimate only)</span></label>
                            <textarea name="condition_body"
                                      x-model="preview"
                                      rows="4"
                                      class="block w-full rounded-lg border-gray-300 bg-gray-50 text-sm text-gray-700 focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white"></textarea>
                        </div>
                    </div>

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
				  Save Estimate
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

<button type="button"
  class="hidden"
  data-modal-target="copy-line-item-modal"
  data-modal-toggle="copy-line-item-modal">
</button>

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

</fieldset>
</form>

{{-- Convert to Sale hidden form --}}
@if($isLocked || $adminOverride)
<form id="make-revision-form" method="POST" action="{{ route('pages.estimates.make-revision', $estimate) }}" class="hidden">
    @csrf
</form>
@endif
@if($isSentLocked)
<form id="estimate-sent-status-form" method="POST" action="{{ route('pages.estimates.sent-status', $estimate) }}" class="hidden">
    @csrf
</form>
@endif

<form id="convert-to-sale-form"
      method="POST"
      action="{{ route('pages.estimates.convert-to-sale', $estimate->id) }}"
      class="hidden">
    @csrf
</form>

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
    var visible = localStorage.getItem(STORAGE_KEY) === 'true';

    function applyVisibility() {
        var display = visible ? '' : 'none';
        document.querySelectorAll('[data-order-qty-header]').forEach(function (th) { th.style.display = display; });
        document.querySelectorAll('[data-order-qty-cell]').forEach(function (td) { td.style.display = display; });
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

    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-order-qty-toggle]')) return;
        visible = !visible;
        localStorage.setItem(STORAGE_KEY, visible ? 'true' : 'false');
        applyVisibility();
    });

    var observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (m) {
            m.addedNodes.forEach(function (node) {
                if (node.nodeType !== 1) return;
                var display = visible ? '' : 'none';
                node.querySelectorAll('[data-order-qty-cell]').forEach(function (td) { td.style.display = display; });
            });
        });
    });
    observer.observe(document.body, { childList: true, subtree: true });
    applyVisibility();
}());

// ── Order Qty auto-sync ───────────────────────────────────────────────────────
(function () {
    function getOrderQtyInput(qtyInput) {
        var td = qtyInput.closest('td');
        if (!td) return null;
        var nextTd = td.nextElementSibling;
        if (!nextTd) return null;
        return nextTd.querySelector('input[name*="[order_qty]"]');
    }

    document.querySelectorAll('input[name*="[quantity]"]').forEach(function (qtyInput) {
        var orderInput = getOrderQtyInput(qtyInput);
        if (!orderInput) return;
        if (orderInput.value === '') {
            orderInput.value = qtyInput.value;
            orderInput.dataset.synced = 'true';
        } else {
            orderInput.dataset.synced = 'false';
        }
    });

    document.addEventListener('input', function (e) {
        if (!e.target.matches('input[name*="[quantity]"]')) return;
        var orderInput = getOrderQtyInput(e.target);
        if (!orderInput) return;
        if (orderInput.dataset.synced !== 'false') {
            orderInput.value = e.target.value;
            orderInput.dataset.synced = 'true';
        }
    });

    document.addEventListener('input', function (e) {
        if (!e.target.matches('input[name*="[order_qty]"]')) return;
        e.target.dataset.synced = 'false';
    });
}());
</script>

<script>
(function () {
    var statusSelect = document.querySelector('select[name="status"]');
    var poInput      = document.getElementById('customer_po');
    var poBadge      = document.getElementById('customer-po-badge');
    var estimateForm = document.querySelector('form[action*="estimates"]');

    function updatePoState() {
        if (!statusSelect || !poInput) return;
        var isApproved = statusSelect.value === 'approved';
        var poFilled   = poInput.value.trim() !== '';

        if (isApproved && !poFilled) {
            poInput.style.borderColor = '#f59e0b';
            poInput.style.backgroundColor = '#fffbeb';
            if (poBadge) poBadge.classList.remove('hidden');
        } else {
            poInput.style.borderColor = '';
            poInput.style.backgroundColor = '';
            if (poBadge) poBadge.classList.add('hidden');
        }
    }

    if (statusSelect) statusSelect.addEventListener('change', updatePoState);
    if (poInput)      poInput.addEventListener('input', updatePoState);
    updatePoState();

    if (estimateForm) {
        estimateForm.addEventListener('submit', function (e) {
            if (!statusSelect || !poInput) return;
            if (statusSelect.value === 'approved' && poInput.value.trim() === '') {
                alert('Enter the customer PO number to approve this estimate.');
                e.preventDefault();
                e.stopImmediatePropagation();
                poInput.focus();
            }
        }, true);
    }
}());
</script>

<script src="{{ versioned_asset('assets/js/rich-notes.js') }}" defer></script>
<script src="{{ versioned_asset('assets/js/estimates/estimate.js') }}" defer></script>
<script src="{{ versioned_asset('assets/js/estimates/estimate_edit.js') }}" defer></script>
<script src="{{ versioned_asset('assets/js/estimates/dropdown_pin.js') }}" defer></script>
<script src="{{ versioned_asset('assets/js/estimates/wide_mode_toggle.js') }}" defer></script>

<script>
(function () {
  'use strict';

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

{{-- Send Email Modal (Alpine.js) --}}
<div x-data="{
        open: false,
        toEmail: '{{ $pmEmail ?: ($jobSiteEmail ?: $parentCustomerEmail) }}',
        customTo: '',
        selected: '{{ !empty($pmEmail) ? 'pm' : (!empty($jobSiteEmail) ? 'jobsite' : (!empty($parentCustomerEmail) ? 'parent' : 'custom')) }}',
        pdfFormat: 'detailed',
        get finalTo() { return this.selected === 'custom' ? this.customTo : this.toEmail; },
        select(val, email) { this.selected = val; this.toEmail = email; }
     }"
     @open-send-email-modal.window="open = true"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center p-4"
     style="background: rgba(0,0,0,0.5)">

    <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl"
         @click.outside="open = false">

        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h5 class="text-base font-semibold text-gray-800">Send Estimate Email</h5>
            <button type="button" @click="open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>

        <form method="POST" action="{{ route('pages.estimates.send-email', $estimate) }}" enctype="multipart/form-data">
            @csrf
            <div class="px-6 py-5 space-y-4 max-h-[70vh] overflow-y-auto">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">To</label>

                    {{-- Recipient quick-select buttons --}}
                    <div class="flex flex-wrap gap-2 mb-2">
                        @if (!empty($pmEmail))
                            <button type="button"
                                    @click="select('pm', '{{ $pmEmail }}')"
                                    :class="selected === 'pm' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                Project Manager{{ $pmName ? ' (' . $pmName . ')' : '' }} — {{ $pmEmail }}
                            </button>
                        @endif

                        @if (!empty($jobSiteEmail))
                            <button type="button"
                                    @click="select('jobsite', '{{ $jobSiteEmail }}')"
                                    :class="selected === 'jobsite' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                Job Site Customer{{ $jobSiteName ? ' (' . $jobSiteName . ')' : '' }} — {{ $jobSiteEmail }}
                            </button>
                        @endif

                        @if (!empty($parentCustomerEmail))
                            <button type="button"
                                    @click="select('parent', '{{ $parentCustomerEmail }}')"
                                    :class="selected === 'parent' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                Parent Customer{{ $parentCustomerName ? ' (' . $parentCustomerName . ')' : '' }} — {{ $parentCustomerEmail }}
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

                    @if (empty($pmEmail) && empty($jobSiteEmail) && empty($parentCustomerEmail))
                        <p class="mt-1.5 text-xs text-yellow-700">No Project Manager, Job Site Customer, or Parent Customer email found on this estimate's opportunity. Use Custom to enter a recipient.</p>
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
                    <input type="text" name="subject"
                           value="{{ $emailSubject }}"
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
                    <a :href="'{{ route('pages.estimates.pdf', $estimate) }}' + (pdfFormat !== 'detailed' ? '?format=' + pdfFormat : '')"
                       target="_blank"
                       class="inline-flex items-center gap-2 px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-700 hover:bg-gray-100 hover:border-gray-300 transition-colors">
                        <svg class="w-4 h-4 text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/>
                        </svg>
                        <span>Estimate-{{ $estimate->estimate_number ?? $estimate->id }}.pdf</span>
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
                    <input type="checkbox" name="request_read_receipt" id="rr_estimate_edit" value="1"
                           class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <label for="rr_estimate_edit" class="text-sm text-gray-600 dark:text-gray-400 cursor-pointer">
                        Request read receipt
                        <span class="text-xs text-gray-400">(tracking pixel + Outlook read request)</span>
                    </label>
                </div>

                <p class="text-xs text-gray-400">
                    @if (auth()->user()->microsoftAccount?->mail_connected)
                        Sending from <strong>{{ auth()->user()->microsoftAccount->email }}</strong> via your personal MS365 account (Track 2).
                    @else
                        Sending from the shared mailbox via Track 1. Connect your MS365 account in <a href="{{ route('pages.settings.email-templates.index') }}" class="underline">Email Templates</a> settings for personal sending.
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
                    Send Estimate
                </button>
            </div>
        </form>

    </div>
</div>

@include('components.modals.box-qty-modal')

<x-modals.sent-email-modal type="estimate" :related-id="$estimate->id" />

@if (! $estimate->opportunity_id)
    <x-modals.link-opportunity-modal :estimate="$estimate" />
@endif

{{-- GPT Tax Warning Modal --}}
<div id="fm-gpt-warn-modal" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-4 bg-black/50">
    <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-6">
        <div class="flex items-start gap-3 mb-5">
            <svg class="w-6 h-6 text-amber-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
            </svg>
            <div>
                <h3 class="text-base font-semibold text-gray-900">Verify Tax Code</h3>
                <p class="mt-1 text-sm text-gray-600">
                    This estimate has no labour or freight items. Materials-only jobs require <strong>GPT (GST + PST)</strong>.
                    The current tax code is <strong id="fm-gpt-warn-current" class="text-gray-900"></strong>.
                </p>
                <p class="mt-2 text-sm text-gray-600">Do you want to continue saving with the current tax code?</p>
            </div>
        </div>
        <div class="flex justify-end gap-3">
            <button type="button" id="fm-gpt-warn-back"
                class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                Go Back
            </button>
            <button type="button" id="fm-gpt-warn-save"
                class="px-4 py-2 text-sm font-medium text-white bg-amber-600 rounded-lg hover:bg-amber-700">
                Save Anyway
            </button>
        </div>
    </div>
</div>
</x-admin-layout>