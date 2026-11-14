<?php

namespace App\Models;

use App\Http\Resources\Admin\ServiceResource;
use App\Traits\ModelTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use HasFactory, ModelTrait;
    public $resource = ServiceResource::class;
    protected $fillable = [
        'name',
        'description',
        'price',
        // Display only: see the migration. Booking is one slot regardless.
        'duration_minutes',
        'status',
        'icon',
        'image',
        'is_featured'
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'duration_minutes' => 'integer',
    ];

    /**
     * The price as the website prints it: "$35", or "$35.50" when there are
     * cents.
     *
     * Before `price` existed the shop typed prices into `description`, and the
     * old homepage printed that column with a dollar sign after it. A service
     * nobody has priced since still carries its number there, so a numeric
     * description stands in — the page shows what it showed before rather
     * than going blank. Anything else in `description` is a description.
     */
    public function displayPrice(): ?string
    {
        $amount = $this->price;

        if ($amount === null && $this->descriptionIsAPrice()) {
            $amount = (float) preg_replace('/[^\d.]/', '', (string) $this->description);
        }

        if ($amount === null) {
            return null;
        }

        $amount = (float) $amount;

        return '$'.(fmod($amount, 1.0) === 0.0
            ? number_format($amount, 0)
            : number_format($amount, 2));
    }

    /** The description, unless it is one of those stored prices. */
    public function displayDescription(): ?string
    {
        $text = trim((string) $this->description);

        return $text === '' || $this->descriptionIsAPrice() ? null : $text;
    }

    /** "30 min", or null for a service with no sensible duration. */
    public function displayDuration(): ?string
    {
        $minutes = (int) $this->duration_minutes;

        return $minutes > 0 ? $minutes.' min' : null;
    }

    private function descriptionIsAPrice(): bool
    {
        return (bool) preg_match('/^\s*\$?\s*\d+(\.\d{1,2})?\s*\$?\s*$/', (string) $this->description);
    }

    /**
     * A service can be sold in the POS only when it has a trusted price.
     */
    public function scopeSellable($query)
    {
        return $query->whereNotNull('price');
    }

    public function isSellable(): bool
    {
        return $this->price !== null;
    }

    public function scopeSearch($query, $request)
    {
        if (!empty($request->search['value'])) {
            $search = '%' . $request->search['value'] . '%';
            return $query->where('name', 'LIKE', $search);
        }
        return $query;
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }
}
