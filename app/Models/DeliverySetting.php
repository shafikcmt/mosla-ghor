<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliverySetting extends Model
{
    protected $fillable = [
        'inside_dhaka_charge',
        'outside_dhaka_charge',
        'free_delivery_minimum_amount',
        'enable_free_delivery',
        'delivery_note',
    ];

    protected $casts = [
        'inside_dhaka_charge'          => 'decimal:2',
        'outside_dhaka_charge'         => 'decimal:2',
        'free_delivery_minimum_amount' => 'decimal:2',
        'enable_free_delivery'         => 'boolean',
    ];

    public static function current(): static
    {
        return static::firstOrCreate([], [
            'inside_dhaka_charge'  => 60,
            'outside_dhaka_charge' => 120,
            'enable_free_delivery' => false,
        ]);
    }
}
