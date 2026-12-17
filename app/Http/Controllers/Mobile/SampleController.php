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

    /**
     * Samples home on the phone: what's checked out right now (one card per checkout),
     * with Check out / Return buttons at the top.
     */
    public function index()
    {
        $open = SampleCheckout::whereNull('returned_at')
            ->whereNotNull('checkout_number')
            ->with(['customer', 'user', 'sample.productStyle.productLine', 'sampleSet.productLine'])
            ->orderBy('id')
            ->get()
            ->groupBy('checkout_number')
            ->map(fn ($lines, $number) => (object) [
                'number'  => $number,
                'first'   => $lines->first(),
                'count'   => $lines->count(),
                'due'     => $lines->min('due_back_at'),
                'overdue' => $lines->contains(fn ($l) => $l->is_overdue),
                'lines'   => $lines,
            ])
            // overdue first, then soonest due
            ->sortBy(fn ($c) => [$c->overdue ? 0 : 1, $c->due?->timestamp ?? PHP_INT_MAX])
            ->values();

        return view('mobile.samples.index', ['checkouts' => $open]);
    }

    /** The full sample list (search / status filter) — was the Samples home. */
    public function browse(Request $request)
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

        return view('mobile.samples.browse', compact('samples', 'search', 'status'));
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

    // -----------------------------------------------------------------------
    // CHECK OUT (several samples / sets in one checkout, scan or search to add)
    // -----------------------------------------------------------------------

    public function newCheckout()
    {
        $staffUsers = User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['installer']))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('mobile.samples.checkout-new', [
            'staffUsers'  => $staffUsers,
            'defaultDays' => (int) Setting::get('sample_checkout_days', 5),
        ]);
    }

    /**
     * Saves through the desktop checkout (same rules, numbering and messages), then
     * lands on the phone's checkout page instead of the desktop one.
     */
    public function storeNewCheckout(Request $request)
    {
        // The card is entered on the checkout page (desktop), never from the phone form
        $request->request->remove('card_number');
        $request->request->remove('card_expiry');
        $request->request->remove('card_name');

        $response = app(\App\Http\Controllers\Pages\SampleController::class)->storeCheckout($request);

        $prefix = rtrim(route('pages.samples.checkouts.index'), '/') . '/';
        if ($response instanceof \Illuminate\Http\RedirectResponse && str_starts_with($response->getTargetUrl(), $prefix)) {
            $number = rawurldecode(\Illuminate\Support\Str::after($response->getTargetUrl(), $prefix));
            return redirect()->route('mobile.samples.checkouts.show', $number);
        }

        return $response;
    }

    /**
     * Turns a scanned QR (or typed code) into a cart line for the phone checkout:
     * sample labels (/scan/SMP-0001) and set labels (/scan/SET-0001) or the bare ID.
     */
    public function lookupForCheckout(Request $request)
    {
        $code = $this->codeFrom((string) $request->input('code'));

        if (str_starts_with($code, 'SET-')) {
            $set = SampleSet::with('productLine')->where('set_id', $code)->first();
            if (! $set) {
                return response()->json(['error' => "No set {$code} found."], 404);
            }
            if ($set->status !== 'active') {
                return response()->json(['error' => "{$set->set_id} isn't available (" . str_replace('_', ' ', $set->status) . ').'], 422);
            }

            return response()->json([
                'cart_key' => 'set-' . $set->id, 'type' => 'set', 'id' => $set->id, 'display_id' => $set->set_id,
                'style_name' => $set->name, 'manufacturer' => $set->productLine?->manufacturer, 'available_qty' => 1,
            ]);
        }

        $sample = Sample::with('productStyle.productLine')->where('sample_id', $code)->first();
        if (! $sample) {
            return response()->json(['error' => $code ? "No sample {$code} found." : 'That QR code isn\'t a sample label.'], 404);
        }
        if ($sample->status === 'discontinued' || $sample->available_qty < 1) {
            return response()->json(['error' => "{$sample->sample_id} has none available to check out."], 422);
        }

        return response()->json([
            'cart_key' => 'sample-' . $sample->id, 'type' => 'sample', 'id' => $sample->id, 'display_id' => $sample->sample_id,
            'style_name' => $sample->productStyle?->name, 'manufacturer' => $sample->productStyle?->productLine?->manufacturer,
            'available_qty' => $sample->available_qty,
        ]);
    }

    // -----------------------------------------------------------------------
    // RETURN — scan a receipt or a sample label, or type the checkout number
    // -----------------------------------------------------------------------

    public function returnScan()
    {
        return view('mobile.samples.return');
    }

    public function findForReturn(Request $request)
    {
        $raw  = trim((string) $request->input('code'));
        $code = $this->codeFrom($raw);

        // A receipt QR (/m/samples/checkouts/CO-0012) or a typed checkout number
        if (preg_match('~samples/checkouts/([^/?#]+)~', $raw, $m)) {
            $code = strtoupper(rawurldecode($m[1]));
        } elseif (preg_match('/^\d+$/', $code)) {
            $code = 'CO-' . str_pad($code, 4, '0', STR_PAD_LEFT);
        }

        if (str_starts_with($code, 'CO-')) {
            return SampleCheckout::where('checkout_number', $code)->exists()
                ? redirect()->route('mobile.samples.checkouts.show', $code)
                : back()->with('error', "No checkout {$code} found.");
        }

        // A sample or set label: open the checkout it's out on
        $lines = SampleCheckout::whereNull('returned_at')
            ->where(fn ($q) => $q->whereHas('sample', fn ($s) => $s->where('sample_id', $code))
                ->orWhereHas('sampleSet', fn ($s) => $s->where('set_id', $code)))
            ->latest('checked_out_at')
            ->get();

        if ($lines->isEmpty()) {
            return back()->with('error', $code ? "{$code} isn't checked out right now." : 'That QR code isn\'t a receipt or sample label.');
        }

        $redirect = redirect()->route('mobile.samples.checkouts.show', $lines->first()->checkout_number);

        return $lines->pluck('checkout_number')->unique()->count() > 1
            ? $redirect->with('error', "{$code} is out on more than one checkout; this is the most recent.")
            : $redirect;
    }

    /** SMP-0001 / SET-0001 / CO-0001 from a scanned URL or typed text. */
    private function codeFrom(string $raw): string
    {
        $raw = trim($raw);
        if (preg_match('~/scan/([A-Za-z]+-\d+)~', $raw, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('~/sample/([A-Za-z]+-\d+)~', $raw, $m)) {
            return strtoupper($m[1]);
        }

        return strtoupper($raw);
    }
}
