<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * In-app PDF viewer for the installed mobile app. Opening a PDF as its own page
 * there leaves no way back (no address bar or back button), so PDFs are shown
 * inside this page instead, with a Close button.
 */
class DocumentViewerController extends Controller
{
    public function show(Request $request)
    {
        $src = (string) $request->query('src', '');

        // Only this site's own paths — never an outside URL
        abort_unless(
            str_starts_with($src, '/') && ! str_starts_with($src, '//') && ! str_contains($src, '\\'),
            404
        );

        return view('mobile.document', [
            'src'   => $src,
            'title' => mb_substr((string) $request->query('title', 'Document'), 0, 80),
        ]);
    }
}
