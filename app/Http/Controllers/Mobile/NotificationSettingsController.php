<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\PushNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Mobile app Notifications page: turn push notifications on/off for this phone,
 * choose which types to get, and send a test.
 */
class NotificationSettingsController extends Controller
{
    public function __construct(private PushNotificationService $push) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $types = collect($this->push->availableTypes($user))->mapWithKeys(fn ($type) => [
            $type => PushNotificationService::TYPES[$type] + ['enabled' => $this->push->wants($user, $type)],
        ]);

        return view('mobile.notifications', [
            'types'        => $types,
            'configured'   => $this->push->isConfigured(),
            'publicKey'    => config('services.webpush.public_key'),
            'deviceCount'  => $user->pushSubscriptions()->count(),
        ]);
    }

    /** Save this phone's push subscription (called by the page after the user allows notifications). */
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint'    => ['required', 'url', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth'   => ['required', 'string', 'max:255'],
        ]);

        // One row per endpoint; if another user signed in on this phone before, it moves to this user
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
            [
                'user_id'    => $request->user()->id,
                'endpoint'   => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        PushSubscription::where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['ok' => true]);
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $user    = $request->user();
        $checked = (array) $request->input('types', []);

        // Store every type this user can see, so a type added later defaults to on
        $prefs = $user->push_preferences ?? [];
        foreach ($this->push->availableTypes($user) as $type) {
            $prefs[$type] = in_array($type, $checked, true);
        }

        $user->forceFill(['push_preferences' => $prefs])->save();

        return back()->with('success', 'Notification settings saved.');
    }

    /** Sends a test straight away (not queued) to every phone this user has turned on. */
    public function test(Request $request): RedirectResponse
    {
        $subscriptions = $request->user()->pushSubscriptions()->get();

        if ($subscriptions->isEmpty()) {
            return back()->with('error', 'Turn on notifications on this phone first.');
        }

        $delivered = $this->push->sendNow($subscriptions, $this->push->payload(
            'Test notification',
            'Notifications are working on this device.',
            route('mobile.notifications'),
            'test',
        ));

        return $delivered > 0
            ? back()->with('success', 'Test sent to ' . $delivered . ' ' . ($delivered === 1 ? 'device' : 'devices') . '.')
            : back()->with('error', 'The test could not be delivered. Turn notifications off and on again on this phone.');
    }
}
