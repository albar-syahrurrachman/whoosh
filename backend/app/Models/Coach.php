<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['train_id', 'coach_number', 'class'])]
class Coach extends Model
{
    public const CLASS_FIRST = 'first';

    public const CLASS_BUSINESS = 'business';

    public const CLASS_PREMIUM_ECONOMY = 'premium_economy';

    public const CLASSES = [
        self::CLASS_FIRST,
        self::CLASS_BUSINESS,
        self::CLASS_PREMIUM_ECONOMY,
    ];

    public function train(): BelongsTo
    {
        return $this->belongsTo(Train::class);
    }

    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }
}
