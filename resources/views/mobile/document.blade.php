<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    {{-- Zoom allowed here (unlike the rest of the app) so PDFs can be read --}}
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#111827">
    <title>{{ $title }}</title>
    <style>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #374151; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .bar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; gap: 8px;
               padding: max(env(safe-area-inset-top), 10px) 12px 10px; background: #111827; color: #fff; }
        .bar h1 { flex: 1; margin: 0; font-size: 15px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .btn { display: inline-flex; align-items: center; gap: 4px; padding: 8px 14px; border-radius: 999px; border: 0;
               background: rgba(255,255,255,.16); color: #fff; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; }
        #pages { padding: 12px 12px calc(env(safe-area-inset-bottom) + 24px); display: flex; flex-direction: column; gap: 12px; }
        #pages canvas { width: 100%; display: block; background: #fff; border-radius: 6px; box-shadow: 0 1px 4px rgba(0,0,0,.4); }
        .msg { color: #e5e7eb; text-align: center; padding: 48px 16px; font-size: 15px; }
        .msg a { color: #93c5fd; }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" class="btn" onclick="closeViewer()" aria-label="Close">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Back
        </button>
        <h1>{{ $title }}</h1>
        <a class="btn" href="{{ $src }}" download>Save</a>
    </div>

    <div id="pages"><div class="msg" id="status">Loading…</div></div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script>
        function closeViewer() {
            if (history.length > 1) { history.back(); } else { location.href = @js(route('mobile.home')); }
        }

        (async () => {
            const status = document.getElementById('status');
            try {
                pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                const pdf       = await pdfjsLib.getDocument({ url: @js($src), withCredentials: true }).promise;
                const container = document.getElementById('pages');
                const width     = container.clientWidth - 24;
                const ratio     = Math.min(window.devicePixelRatio || 1, 3);

                for (let n = 1; n <= pdf.numPages; n++) {
                    const page     = await pdf.getPage(n);
                    const base     = page.getViewport({ scale: 1 });
                    const viewport = page.getViewport({ scale: (width / base.width) * ratio });
                    const canvas   = document.createElement('canvas');
                    canvas.width   = Math.floor(viewport.width);
                    canvas.height  = Math.floor(viewport.height);
                    container.appendChild(canvas);
                    await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
                    if (n === 1) status.remove();
                }
            } catch (e) {
                status.innerHTML = 'This document couldn\'t be shown here. <a href="' + @js($src) + '" download>Download it instead</a>.';
            }
        })();
    </script>
</body>
</html>
