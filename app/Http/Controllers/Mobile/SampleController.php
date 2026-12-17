<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Sample;
use App\Models\SampleCheckout;
use App\Models\SampleSet;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

class SampleController extends Controller
{
    // -----------------------------------------------------------------------
    // INDEX — sample listing
    // -----------------------------------------------------------------------

    public function index(Request $request)
    {
        $search = $request->input('search');
        $status = $request->input('status', 'active');

        $query = Sample::with(['productStyle.productLine'])->whereNull('deleted_at');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('sample_id', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%")
                  ->orWhereHas('productStyle', fn ($q) =>
                      $q->where('name', 'like', "%{$search}%")
                  )
                  ->orWhereHas('productStyle.productLine', fn ($q) =>
                      $q->where('name', 'like', "%{$search}%")
                  );
            });
        }

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $samples = $query->orderBy('sample_id')->paginate(25)->withQueryString();

        return view('mobile.samples.index', compact('samples', 'search', 'status'));
    }

    // -----------------------------------------------------------------------
    // SHOW — product info page (scanned from QR)
    // -----------------------------------------------------------------------

    public function show(string $sampleId)
    {
        // Support both SMP-xxxx (individual) and SET-xxxx (set) IDs
        if (str_starts_with($sampleId, 'SET-')) {
            $sampleSet = SampleSet::where('set_id', $sampleId)
                ->with(['productLine', 'items.productStyle', 'activeCheckout'])
                ->firstOrFail();

            return view('mobile.samples.show-set', compact('sampleSet'));
        }


        $sample = Sample::where('sample_id', $sampleId)
            ->with([
                'productStyle.productLine',
                'productStyle.photos',
                'activeCheckouts',
            ])
            ->firstOrFail();

        return view('mobile.samples.show', compact('sample'));
    }

    // -----------------------------------------------------------------------
    // SET CHECKOUT FORM
    // -----------------------------------------------------------------------

    public function checkoutSet(string $setId)
    {
        $sampleSet = SampleSet::where('set_id', $setId)
            ->with(['productLine'])
            ->firstOrFail();

        if ($sampleSet->status !== 'active') {
            return redirect()->route('mobile.samples.show', $setId)
                ->with('error', 'This set is not available for checkout.');
        }

        $customers  = Customer::orderBy('company_name')->get(['id', 'company_name', 'name', 'phone', 'email']);
        $staffUsers = User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['installer']))
            ->orderBy('name')->get(['id', 'name']);
        $defaultDays = (int) Setting::get('sample_checkout_days', 5);

        return view('mobile.samples.checkout-set', compact('sampleSet', 'customers', 'staffUsers', 'defaultDays'));
    }

    // -----------------------------------------------------------------------
    // SET CHECKOUT STORE
    // -----------------------------------------------------------------------

    public function storeCheckoutSet(Request $request, string $setId)
    {
        $sampleSet = SampleSet::where('set_id', $setId)->firstOrFail();

        if ($sampleSet->status !== 'active') {
            return back()->with('error', 'This set is not available for checkout.');
        }

        $validated = $request->validate([
            'checkout_type'  => ['required', 'in:customer,staff'],
            'due_back_at'    => ['nullable', 'date', 'after_or_equal:today'],
            'customer_id'    => ['nullable', 'exists:customers,id'],
            'customer_name'  => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'user_id'        => ['nullable', 'exists:users,id'],
            'notes'          => ['nullable', 'string', 'max:255'],
        ]);
        // The form's "Destination / Notes" field posts as `notes`, but sample_checkouts
        // has no `notes` column — it uses `destination` (same field the desktop checkout
        // page writes to), so map it there instead of dropping it.

        if ($validated['checkout_type'] === 'customer'
            && empty($validated['customer_id'])
            && empty($validated['customer_name'])) {
            return back()->withErrors(['customer_name' => 'Please select a customer or enter a name.'])->withInput();
        }

        if (! empty($validated['customer_id'])) {
            $customer = Customer::find($validated['customer_id']);
            $validated['customer_name']  = $validated['customer_name']  ?: ($customer->company_name ?: $customer->name);
            $validated['customer_phone'] = $validated['customer_phone'] ?: $customer->phone;
            $validated['customer_email'] = $validated['customer_email'] ?: $customer->email;
        }

        SampleCheckout::create([
            'sample_id'      => null,
            'sample_set_id'  => $sampleSet->id,
            'checkout_type'  => $validated['checkout_type'],
            'customer_id'    => $validated['customer_id'] ?? null,
            'customer_name'  => $validated['customer_name'] ?? null,
            'customer_phone' => $validated['customer_phone'] ?? null,
            'customer_email' => $validated['customer_email'] ?? null,
            'user_id'        => $validated['user_id'] ?? null,
            'destination'    => $validated['notes'] ?? null,
            'due_back_at'    => $validated['due_back_at'] ?? null,
        ]);

        $sampleSet->update(['status' => 'checked_out']);

        return redirect()->route('mobile.samples.show', $setId)
            ->with('success', "{$setId} checked out successfully.");
    }

    // -----------------------------------------------------------------------
    // CHECKOUT FORM
    // -----------------------------------------------------------------------

    public function checkout(string $sampleId)
    {
        $sample = Sample::where('sample_id', $sampleId)
            ->with(['productStyle.productLine'])
            ->firstOrFail();

        if ($sample->available_qty <= 0) {
            return redirect()->route('mobile.samples.show', $sampleId)
                ->with('error', 'No copies of this sample are currently available for checkout.');
        }

        $customers = Customer::orderBy('company_name')->get(['id', 'company_name', 'name', 'phone', 'email']);
        $staffUsers = User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['installer']))
            ->orderBy('name')->get(['id', 'name']);

        $defaultDays = (int) Setting::get('sample_checkout_days', 5);

        return view('mobile.samples.checkout', compact('sample', 'customers', 'staffUsers', 'defaultDays'));
    }

    // -----------------------------------------------------------------------
    // CHECKOUT STORE
    // -----------------------------------------------------------------------

    public function storeCheckout(Request $request, string $sampleId)
    {
        $sample = Sample::where('sample_id', $sampleId)->firstOrFail();

        if ($sample->available_qty <= 0) {
            return back()->with('error', 'No copies of this sample are currently available.');
        }

        $validated = $request->validate([
            'checkout_type'  => ['required', 'in:customer,staff'],
            'qty_checked_out'=> ['required', 'integer', 'min:1', 'max:' . $sample->available_qty],
            'due_back_at'    => ['nullable', 'date', 'after_or_equal:today'],
            'destination'    => ['nullable', 'string', 'max:255'],

            // Customer fields
            'customer_id'    => ['nullable', 'exists:customers,id'],
            'customer_name'  => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'customer_email' => ['nullable', 'email', 'max:255'],

            // Staff fields
            'user_id'        => ['nullable', 'exists:users,id'],
        ]);

        // Require at least a name for customer checkout
        if ($validated['checkout_type'] === 'customer'
            && empty($validated['customer_id'])
            && empty($validated['customer_name'])) {
            return back()->withErrors(['customer_name' => 'Please select a customer or enter a name.'])->withInput();
        }

        // Pull contact info from existing customer if selected
        if (! empty($validated['customer_id'])) {
            $customer = Customer::find($validated['customer_id']);
            $validated['customer_name']  = $validated['customer_name']  ?: ($customer->company_name ?: $customer->name);
            $validated['customer_phone'] = $validated['customer_phone'] ?: $customer->phone;
            $validated['customer_email'] = $validated['customer_email'] ?: $customer->email;
        }

        SampleCheckout::create($validated + ['sample_id' => $sample->id]);

        // Flip sample status to checked_out if all qty is now out
        if ($sample->fresh()->available_qty <= 0) {
            $sample->update(['status' => 'checked_out']);
        }

        return redirect()->route('mobile.samples.show', $sampleId)
            ->with('success', 'Sample checked out successfully.');
    }

    // -----------------------------------------------------------------------
    // CHECKOUT RETURN — opened from the QR code on the checkout receipt
    // -----------------------------------------------------------------------

    public function checkoutShow(string $checkoutNumber)
    {
        $items = SampleCheckout::where('checkout_number', $checkoutNumber)
            ->with(['sample.productStyle.productLine', 'sampleSet.productLine', 'customer', 'user'])
            ->orderBy('id')
            ->get();

        abort_if($items->isEmpty(), 404);

        return view('mobile.samples.checkout-return', [
            'checkoutNumber' => $checkoutNumber,
            'items'          => $items,
            'first'          => $items->first(),
        ]);
    }

    public function checkoutReturn(Request $request, string $checkoutNumber)
    {
        $data = $request->validate([
            'mode'         => ['required', 'in:all,selected'],
            'items'        => ['array'],
            'items.*'      => ['integer'],
            'return_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $open = SampleCheckout::where('checkout_number', $checkoutNumber)
            ->whereNull('returned_at')
            ->with(['sample', 'sampleSet'])
            ->get();

        abort_if(! SampleCheckout::where('checkout_number', $checkoutNumber)->exists(), 404);

        $toReturn = $data['mode'] === 'all'
            ? $open
            : $open->whereIn('id', $data['items'] ?? []);

        if ($toReturn->isEmpty()) {
            return back()->with('error', $open->isEmpty()
                ? 'Everything on this checkout has already been returned.'
                : 'Tick the items being returned first.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($toReturn, $data) {
            foreach ($toReturn as $line) {
                $line->markReturned($data['return_notes'] ?? null);
            }
        });

        $left = $open->count() - $toReturn->count();

        return redirect()->route('mobile.samples.checkouts.show', $checkoutNumber)->with('success',
            $toReturn->count() . ' ' . \Illuminate\Support\Str::plural('item', $toReturn->count()) . ' returned. '
            . ($left ? "{$left} still out." : 'Everything on this checkout is back.'));
    }
}
