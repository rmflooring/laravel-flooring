{{--
    Camera QR scanner. Fires a `qr-scanned` browser event with { text } when it reads a code.
    Uses the phone's built-in detector where there is one (Android Chrome), otherwise jsQR
    (iPhone Safari). If the camera can't be opened, it falls back to taking a photo.
    $label: button text.
--}}
@once
    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
    <script>
        window.qrScanner = function () {
            return {
                on: false, error: '', stream: null, timer: null, detector: null,
                async start() {
                    this.error = '';
                    if (!navigator.mediaDevices?.getUserMedia) { this.$refs.photo.click(); return; }
                    try {
                        this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
                    } catch (e) {
                        this.error = 'Couldn\'t open the camera. Allow camera access, or take a photo of the code instead.';
                        return;
                    }
                    this.on = true;
                    await this.$nextTick();
                    const v = this.$refs.video;
                    v.srcObject = this.stream;
                    await v.play().catch(() => {});
                    if ('BarcodeDetector' in window) {
                        try { this.detector = new BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { this.detector = null; }
                    }
                    this.timer = setInterval(() => this.tick(), 250);
                },
                async tick() {
                    const v = this.$refs.video;
                    if (!v || v.readyState < 2) return;
                    let text = null;
                    if (this.detector) {
                        try { const r = await this.detector.detect(v); if (r.length) text = r[0].rawValue; } catch (e) { this.detector = null; }
                    } else if (window.jsQR) {
                        const c = this.$refs.canvas, w = v.videoWidth, h = v.videoHeight;
                        c.width = w; c.height = h;
                        const ctx = c.getContext('2d', { willReadFrequently: true });
                        ctx.drawImage(v, 0, 0, w, h);
                        const r = jsQR(ctx.getImageData(0, 0, w, h).data, w, h, { inversionAttempts: 'dontInvert' });
                        if (r) text = r.data;
                    }
                    if (text) { this.stop(); if (navigator.vibrate) navigator.vibrate(60); this.$dispatch('qr-scanned', { text }); }
                },
                stop() {
                    clearInterval(this.timer); this.timer = null;
                    this.stream?.getTracks().forEach(t => t.stop()); this.stream = null;
                    this.on = false;
                },
                fromPhoto(e) {
                    const file = e.target.files[0]; if (!file) return;
                    const img = new Image();
                    img.onload = () => {
                        const c = this.$refs.canvas, scale = Math.min(1, 1600 / Math.max(img.width, img.height));
                        c.width = img.width * scale; c.height = img.height * scale;
                        const ctx = c.getContext('2d', { willReadFrequently: true });
                        ctx.drawImage(img, 0, 0, c.width, c.height);
                        const r = window.jsQR ? jsQR(ctx.getImageData(0, 0, c.width, c.height).data, c.width, c.height) : null;
                        URL.revokeObjectURL(img.src);
                        e.target.value = '';
                        if (r) { this.error = ''; this.$dispatch('qr-scanned', { text: r.data }); }
                        else this.error = 'No QR code found in that photo. Try again closer up.';
                    };
                    img.src = URL.createObjectURL(file);
                },
            };
        };
    </script>
@endonce

<div x-data="qrScanner()" @keydown.escape.window="stop()" class="space-y-2">
    <button type="button" x-show="!on" @click="start()"
            class="flex items-center justify-center w-full gap-2 px-6 py-3.5 text-base font-semibold text-white bg-amber-600 rounded-xl hover:bg-amber-700 shadow-sm">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 013.75 9.375v-4.5zM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 01-1.125-1.125v-4.5zM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0113.5 9.375v-4.5z"/><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 6.75h.75v.75h-.75v-.75zM6.75 16.5h.75v.75h-.75v-.75zM16.5 6.75h.75v.75h-.75v-.75zM13.5 13.5h.75v.75h-.75v-.75zM13.5 19.5h.75v.75h-.75v-.75zM19.5 13.5h.75v.75h-.75v-.75zM19.5 19.5h.75v.75h-.75v-.75zM16.5 16.5h.75v.75h-.75v-.75z"/></svg>
        {{ $label ?? 'Scan QR code' }}
    </button>

    <div x-show="on" x-cloak class="relative rounded-xl overflow-hidden bg-black">
        <video x-ref="video" playsinline muted class="w-full" style="max-height:60vh;object-fit:cover"></video>
        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
            <div style="width:60%;aspect-ratio:1;border:3px solid rgba(255,255,255,.85);border-radius:16px"></div>
        </div>
        <button type="button" @click="stop()"
                class="absolute top-2 right-2 px-3 py-1.5 rounded-lg text-sm font-semibold" style="background:rgba(0,0,0,.6);color:#fff">Cancel</button>
        <p class="absolute left-0 right-0 text-center text-xs" style="bottom:8px;color:#fff;text-shadow:0 1px 2px #000">Point at the QR code</p>
    </div>

    <canvas x-ref="canvas" class="hidden"></canvas>
    <input x-ref="photo" type="file" accept="image/*" capture="environment" class="hidden" @change="fromPhoto($event)">

    <p x-show="error" x-cloak class="text-sm" style="color:#b91c1c" x-text="error"></p>
    <button type="button" x-show="!on && error" x-cloak @click="$refs.photo.click()" class="text-sm font-semibold text-blue-600">Take a photo of the code instead</button>
</div>
