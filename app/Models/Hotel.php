<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Hotel extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'city',
        'province',
        'description',
        'image',
        'rating',
        'address',
        'maps_url',
        'latitude',
        'longitude',
        'is_featured',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'decimal:1',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function verifiedReviews(): HasMany
    {
        return $this->reviews()->whereHas('reservation', function (Builder $reservation): void {
            $reservation
                ->whereColumn('reservations.hotel_id', 'reviews.hotel_id')
                ->where('status', 'confirmed')
                ->where(function (Builder $checkout): void {
                    $checkout->whereDate('check_out', '<', today())
                        ->orWhere(function (Builder $sameDay): void {
                            $sameDay->whereDate('check_out', today())
                                ->whereTime('check_out_time', '<=', now()->format('H:i:s'));
                        });
                })
                ->whereHas('room', fn (Builder $room): Builder => $room
                    ->whereColumn('rooms.hotel_id', 'reservations.hotel_id'));
        });
    }

    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(Facility::class, 'facility_hotel')
            ->where('scope', 'public')
            ->orderBy('sort_order');
    }

    public function cancellationPolicies(): HasMany
    {
        return $this->hasMany(CancellationPolicy::class)->orderBy('sort_order');
    }

    public function getAverageRatingAttribute(): ?float
    {
        $average = $this->attributes['reviews_avg_rating'] ?? null;

        if ($average === null && $this->relationLoaded('verifiedReviews')) {
            $average = $this->verifiedReviews->avg('rating');
        }

        if ($average === null) {
            $average = $this->verifiedReviews()->avg('rating');
        }

        return $average === null ? null : round((float) $average, 1);
    }

    public function getReviewsCountAttribute(): int
    {
        if (array_key_exists('reviews_count', $this->attributes)) {
            return (int) $this->attributes['reviews_count'];
        }

        return $this->relationLoaded('verifiedReviews')
            ? $this->verifiedReviews->count()
            : $this->verifiedReviews()->count();
    }

    public function scopeWithReviewSummary(Builder $query): void
    {
        $query
            ->withAvg('verifiedReviews as reviews_avg_rating', 'rating')
            ->withCount(['verifiedReviews as reviews_count']);

        foreach (range(1, 5) as $rating) {
            $query->withCount([
                'verifiedReviews as rating_'.$rating.'_count' => fn (Builder $reviews): Builder => $reviews
                    ->where('rating', $rating),
            ]);
        }
    }
}
