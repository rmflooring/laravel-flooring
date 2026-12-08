<x-mobile-layout title="Notifications">

    <div>
        <h1 class="text-lg font-bold text-gray-900 dark:text-white">Notifications</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400">Get alerts on this phone, even when the app is closed.</p>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-700 dark:bg-green-900/20 dark:text-green-400">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-700 dark:bg-red-900/20 dark:text-red-400">{{ session('error') }}</div>
    @endif

    @if (! $configured)
        <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Notifications aren't set up on the server yet (push keys missing). Ask an admin.
        </div>
    @else

    {{-- This phone: on / off --}}
    <div x-data="pushSetup(@js($publicKey))" x-init="init()"
         class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 px-5 py-4 shadow-sm space-y-3">

        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="font-semibold text-sm text-gray-900 dark:text-white">This phone</p>
                <p class="text-xs" :class="enabled ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400'"
                   x-text="statusText"></p>
            </div>
            <template x-if="supported && ! needsInstall && ! blocked">
                <button type="button" @click="enabled ? disable() : enable()" :disabled="busy"
                        class="rounded-lg px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                        :style="enabled ? 'background:#6b7280' : 'background:#1d4ed8'"
                        x-text="busy ? 'Working…' : (enabled ? 'Turn off' : 'Turn on')"></button>
            </template>
        </div>

        {{-- iPhone: web push only works once the app is on the Home Screen --}}
        <div x-show="needsInstall" x-cloak class="rounded-lg bg-blue-50 px-3 py-3 text-sm text-blue-800 dark:bg-blue-900/20 dark:text-blue-300">
            <p class="font-semibold mb-1">On iPhone, add the app to your Home Screen first:</p>
            <ol class="list-decimal pl-5 space-y-0.5">
                <li>Tap the <strong>Share</strong> button in Safari.</li>
                <li>Choose <strong>Add to Home Screen</strong>, then <strong>Add</strong>.</li>
                <li>Open <strong>Floor Manager</strong> from your Home Screen and come back to this page.</li>
            </ol>
            <p class="mt-1 text-xs">Needs iOS 16.4 or newer.</p>
        </div>

        <div x-show="blocked" x-cloak class="rounded-lg bg-amber-50 px-3 py-3 text-sm text-amber-800">
            Notifications are blocked for this app. Allow them in your phone's settings
            (Settings → Notifications → Floor Manager, or the browser's site settings), then reload this page.
        </div>

        <div x-show="! supported && ! needsInstall" x-cloak class="rounded-lg bg-gray-50 px-3 py-3 text-sm text-gray-600">
            This browser doesn't support notifications. On Android use Chrome; on iPhone add the app to your Home Screen.
        </div>

        <p x-show="error" x-cloak class="text-sm text-red-600" x-text="error"></p>

        @if ($deviceCount > 0)
            <form method="POST" action="{{ route('mobile.notifications.test') }}">
                @csrf
                <button type="submit" class="text-sm font-medium text-blue-600 dark:text-blue-400">Send a test notification</button>
                <span class="text-xs text-gray-400">· on {{ $deviceCount }} {{ $deviceCount === 1 ? 'device' : 'devices' }}</span>
            </form>
        @endif
    </div>

    {{-- What to get --}}
    <form method="POST" action="{{ route('mobile.notifications.preferences') }}"
          class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
        @csrf
        <div class="px-5 pt-4 pb-2">
            <p class="font-semibold text-sm text-gray-900 dark:text-white">Notify me about</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">Applies to every device you turn notifications on for.</p>
        </div>

        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse ($types as $key => $type)
                <label class="flex items-start gap-3 px-5 py-3">
                    <input type="checkbox" name="types[]" value="{{ $key }}" @checked($type['enabled'])
                           class="mt-0.5 h-5 w-5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    <span>
                        <span class="block text-sm font-medium text-gray-900 dark:text-white">{{ $type['label'] }}</span>
                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $type['help'] }}</span>
                    </span>
                </label>
            @empty
                <p class="px-5 py-3 text-sm text-gray-500">No notification types available for your account.</p>
            @endforelse
        </div>

        <div class="px-5 py-3 bg-gray-50 dark:bg-gray-700/40">
            <button type="submit" class="w-full rounded-lg px-4 py-2.5 text-sm font-medium text-white" style="background:#1d4ed8">Save</button>
        </div>
    </form>

    @endif

    <script>
        function pushSetup(publicKey) {
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const post = (url, body) => fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(body),
            }).then(r => { if (! r.ok) throw new Error('Server error ' + r.status); return r.json(); });

            const keyBytes = (base64) => {
                const pad = '='.repeat((4 - base64.length % 4) % 4);
                const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
                return Uint8Array.from([...raw].map(c => c.charCodeAt(0)));
            };

            const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
            const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

            return {
                supported: 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,
                needsInstall: isIos && ! standalone,
                blocked: false,
                enabled: false,
                busy: false,
                error: '',
                get statusText() {
                    if (this.needsInstall) return 'Add to Home Screen to turn on';
                    if (! this.supported) return 'Not supported in this browser';
                    if (this.blocked) return 'Blocked in phone settings';
                    return this.enabled ? 'Notifications are on' : 'Notifications are off';
                },
                async registration() {
                    await navigator.serviceWorker.register('/sw.js');
                    return navigator.serviceWorker.ready;
                },
                async init() {
                    if (! this.supported || this.needsInstall) return;
                    this.blocked = Notification.permission === 'denied';
                    try {
                        const sub = await (await this.registration()).pushManager.getSubscription();
                        this.enabled = !! sub && Notification.permission === 'granted';
                        // Re-send so the server has it (e.g. after another user signed in on this phone)
                        if (this.enabled) await post(@js(route('mobile.notifications.subscribe')), sub.toJSON());
                    } catch (e) { /* leave as off */ }
                },
                async enable() {
                    this.busy = true; this.error = '';
                    try {
                        const permission = await Notification.requestPermission();
                        if (permission !== 'granted') {
                            this.blocked = permission === 'denied';
                            throw new Error('Notifications were not allowed.');
                        }
                        const reg = await this.registration();
                        const sub = (await reg.pushManager.getSubscription())
                            || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey) });
                        await post(@js(route('mobile.notifications.subscribe')), sub.toJSON());
                        this.enabled = true;
                        window.location.reload(); // shows the test button
                    } catch (e) {
                        this.error = e.message || 'Could not turn on notifications.';
                    } finally {
                        this.busy = false;
                    }
                },
                async disable() {
                    this.busy = true; this.error = '';
                    try {
                        const sub = await (await this.registration()).pushManager.getSubscription();
                        if (sub) {
                            await post(@js(route('mobile.notifications.unsubscribe')), { endpoint: sub.endpoint });
                            await sub.unsubscribe();
                        }
                        this.enabled = false;
                        window.location.reload();
                    } catch (e) {
                        this.error = e.message || 'Could not turn off notifications.';
                    } finally {
                        this.busy = false;
                    }
                },
            };
        }
    </script>
</x-mobile-layout>
