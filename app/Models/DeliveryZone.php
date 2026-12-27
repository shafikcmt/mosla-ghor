<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryZone extends Model
{
    protected $fillable = [
        'zone_name',
        'zone_type',
        'delivery_charge',
        'delivery_days',
        'free_delivery_enabled',
        'free_delivery_minimum_amount',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'delivery_charge'              => 'decimal:2',
        'free_delivery_minimum_amount' => 'decimal:2',
        'free_delivery_enabled'        => 'boolean',
        'is_active'                    => 'boolean',
        'sort_order'                   => 'integer',
    ];

    public function locations(): HasMany
    {
        return $this->hasMany(DeliveryLocation::class, 'zone_id');
    }

    public function activeLocations(): HasMany
    {
        return $this->hasMany(DeliveryLocation::class, 'zone_id')
            ->where('is_active', true)
            ->orderBy('location_name');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function chargeFor(?DeliveryLocation $location, float $subtotal): float
    {
        $freeFrom = $this->freeDeliveryFrom();
        if ($freeFrom !== null && $subtotal >= $freeFrom) {
            return 0.0;
        }

        // Location charge overrides zone charge
        return $location?->delivery_charge !== null
            ? (float) $location->delivery_charge
            : (float) $this->delivery_charge;
    }

    /**
     * Subtotal from which this zone ships free, or null when it never does.
     * The main switch and the general amount live in Admin → ডেলিভারি সেটিং; a zone can opt
     * out, or set its own amount.
     */
    public function freeDeliveryFrom(?DeliverySetting $settings = null): ?float
    {
        $settings ??= DeliverySetting::current();
        if (! $settings->enable_free_delivery || ! ($this->free_delivery_enabled ?? true)) {
            return null;
        }
        $amount = $this->free_delivery_minimum_amount ?? $settings->free_delivery_minimum_amount;

        return $amount !== null ? (float) $amount : null;
    }

    /** "২–৩ দিন": this zone's own delivery time, or null when none is set. */
    public function deliveryTimeText(): ?string
    {
        $days = trim((string) $this->delivery_days);
        if ($days === '') {
            return null;
        }

        // Bare numbers get "দিন"; anything the admin wrote in words stays as written.
        return preg_match('/^[\d০-৯\s–—-]+$/u', $days) ? $days.' দিন' : $days;
    }
}
