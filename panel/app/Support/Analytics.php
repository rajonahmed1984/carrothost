<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Http\Request;

/**
 * Which pages may load GA4 and the Meta Pixel. Both report the page's full address, so a page
 * whose address holds a secret (a pay link, a password reset) must not load them.
 */
class Analytics
{
    public const GA4_ID = 'G-7XG87P2EWR';

    public const META_PIXEL_ID = '495352291510857';

    /** Both tags load and see the page's address. */
    public const FULL = 'full';

    /** A pay link: no tags; resources/js/track.ts reports a purchase with a cleaned address. */
    public const PAY_LINK = 'pay-link';

    /** Nothing is reported. */
    public const OFF = 'off';

    public static function mode(Request $request): string
    {
        $path = '/'.ltrim($request->path(), '/');
        if (preg_match('#^/admin(/|$)#i', $path)) {
            return self::OFF;
        }

        // A sign-in page carries the page to return to, encoded once more each time it is passed on.
        $address = $path.'?'.$request->server('QUERY_STRING');
        for ($i = 0; $i < 4; $i++) {
            $address = rawurldecode($address);
        }

        if (preg_match('#reset-password/|token=|[?&]email=#i', $address)) {
            return self::OFF;
        }
        if (preg_match('#/pay/'.Invoice::PAY_TOKEN_PATTERN.'#i', $address)) {
            return preg_match('#^/pay/#i', $path) ? self::PAY_LINK : self::OFF;
        }

        return self::FULL;
    }
}
