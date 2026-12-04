<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\CancellationPolicy;
use App\Support\BookingSearchState;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoomController
{
    public function show(Request $request, Room $room): View
    {
        $filters = BookingSearchState::merge($request, [
            'destination' => '',
            'checkin' => now()->toDateString(),
            'checkin_time' => '14:00',
            'checkout' => now()->addDays(3)->toDateString(),
            'checkout_time' => '12:00',
            'guests' => 2,
            'rooms' => 1,
        ], $request->validate([
            'destination' => ['sometimes', 'nullable', 'string', 'max:100'],
            'checkin' => ['sometimes', 'date', 'after_or_equal:today'],
            'checkin_time' => ['sometimes', 'date_format:H:i'],
            'checkout' => ['sometimes', 'date', 'after:checkin'],
            'checkout_time' => ['sometimes', 'date_format:H:i'],
            'guests' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'rooms' => ['sometimes', 'integer', 'min:1', 'max:5'],
        ]));
        BookingSearchState::store($request, $filters);

        $room->load([
            'facilities' => fn ($query) => $query
                ->select(['facilities.id', 'facilities.name', 'facilities.description', 'facilities.icon', 'facilities.badge'])
                ->where('is_active', true),
            'hotel' => fn ($query) => $query
                ->select([
                    'id',
                    'name',
                    'slug',
                    'image',
                    'city',
                    'province',
                    'rating',
                    'address',
                    'maps_url',
                    'latitude',
                    'longitude',
                    'is_active',
                ])
                ->withReviewSummary()
                ->withAvg('verifiedReviews as reviews_avg_cleanliness', 'cleanliness')
                ->withAvg('verifiedReviews as reviews_avg_comfort', 'comfort')
                ->withAvg('verifiedReviews as reviews_avg_location', 'location')
                ->withAvg('verifiedReviews as reviews_avg_service', 'service')
                ->with([
                    'facilities' => fn ($facilities) => $facilities
                        ->select(['facilities.id', 'facilities.name', 'facilities.description', 'facilities.icon', 'facilities.badge'])
                        ->where('is_active', true),
                    'cancellationPolicies' => fn ($policies) => $policies->select([
                        'id',
                        'hotel_id',
                        'title',
                        'description',
                        'refund_percent',
                        'sort_order',
                    ]),
                ]),
        ]);



        $policies = $room->hotel->cancellationPolicies;
        if ($policies->isEmpty()) {
            $policies = CancellationPolicy::query()
                ->select(['id', 'title', 'description', 'refund_percent', 'sort_order'])
                ->whereNull('hotel_id')
                ->orderBy('sort_order')
                ->get();
        }

        $activeReservation = $request->user()?->reservations()
            ->select(['id', 'check_in', 'check_out'])
            ->where('room_id', $room->id)
            ->whereIn('status', ['pending', 'confirmed', 'checked_in'])
            ->whereDate('check_out', '>=', today())
            ->where(function ($query): void {
                $query->where('status', '!=', 'pending')
                    ->orWhereNull('expires_at')
                    ->orWhere('expires_at', '>', now())
                    ->orWhereNotNull('payment_proof');
            })
            ->orderBy('check_in')
            ->first();

        return view('rooms.show', [
            'room' => $room,
            'filters' => $filters,
            'policies' => $policies,
            'activeReservation' => $activeReservation,
        ]);

        abort_unless($room->is_active && $room->hotel->is_active, 404);
    }
}
