<?php

namespace App\Support;

use Illuminate\Http\Request;

final class BookingSearchState
{
    private const SESSION_KEY = 'booking.search_filters';

    private const FILTER_KEYS = [
        'destination',
        'checkin',
        'checkin_time',
        'checkout',
        'checkout_time',
        'guests',
        'rooms',
    ];

    public static function get(Request $request): array
    {
        return array_intersect_key(
            (array) $request->session()->get(self::SESSION_KEY, []),
            array_flip(self::FILTER_KEYS),
        );
    }

    public static function merge(Request $request, array $defaults, array $provided): array
    {
        return array_replace($defaults, self::get($request), $provided);
    }

    public static function store(Request $request, array $filters): void
    {
        $request->session()->put(
            self::SESSION_KEY,
            array_intersect_key($filters, array_flip(self::FILTER_KEYS)),
        );
    }
}
