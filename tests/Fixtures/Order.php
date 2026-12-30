<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use SoftDeletes;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * An order with everything a test does not care about already filled in.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function fake(array $attributes = []): self
    {
        return self::query()->create([
            'customer_id' => $attributes['customer_id'] ?? Customer::query()->create(['name' => 'Someone Else'])->getKey(),
            'reference' => 'ORD-'.fake()->unique()->numerify('######'),
            'status' => Status::Draft,
            'total' => 100,
            'ordered_on' => '2026-05-10',
            ...$attributes,
        ]);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['status' => Status::class];
    }
}
