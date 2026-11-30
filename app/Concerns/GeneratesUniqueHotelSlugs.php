<?php

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * Generates a slug unique within the active hotel.
 *
 * Tenant models using this trait get stable, readable slugs without accepting
 * a client-supplied slug. The global hotel scope keeps the uniqueness check
 * inside the current hotel.
 */
trait GeneratesUniqueHotelSlugs
{
    protected static function generateUniqueHotelSlug(string $name, ?int $excludeId = null): string
    {
        $base = Str::slug($name) ?: 'item';

        $query = static::query()
            ->where(function ($query) use ($base): void {
                $query->where('slug', $base)
                    ->orWhere('slug', 'like', $base.'-%');
            });

        if ($excludeId !== null) {
            $query->whereKeyNot($excludeId);
        }

        $slugs = $query->pluck('slug');

        $highestSuffix = $slugs
            ->map(function (string $slug) use ($base): ?int {
                if ($slug === $base) {
                    return 0;
                }

                if (preg_match('/^'.preg_quote($base, '/').'-(\d+)$/', $slug, $matches)) {
                    return (int) $matches[1];
                }

                return null;
            })
            ->filter(fn (?int $suffix) => $suffix !== null)
            ->max() ?? 0;

        return $slugs->isEmpty() ? $base : $base.'-'.($highestSuffix + 1);
    }

    /**
     * Register the slug hook. Call from a model's boot() after parent::boot().
     */
    protected static function bootGeneratesUniqueHotelSlugs(): void
    {
        static::saving(function (self $model): void {
            if (empty($model->slug) || $model->isDirty('name')) {
                $model->slug = static::generateUniqueHotelSlug($model->name, $model->id);
            }
        });
    }
}
