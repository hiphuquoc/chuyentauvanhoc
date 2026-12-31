<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Share\ShareCard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ShareCardController extends Controller
{
    public function show(Request $request): Response
    {
        $source = (string) $request->query('u', '');
        $signature = (string) $request->query('s', '');
        if (! ShareCard::valid($source, $signature)) {
            abort(404);
        }

        try {
            $jpeg = ShareCard::jpeg($source);
        } catch (\Throwable) {
            $jpeg = ShareCard::jpeg('');
        }

        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
