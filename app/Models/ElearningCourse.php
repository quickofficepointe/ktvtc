<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * An online self-paced course sold on the website and delivered on the Moodle portal.
 */
class ElearningCourse extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title', 'slug', 'summary', 'description', 'cover_image', 'price',
        'moodle_course_id', 'access_days', 'duration_text', 'course_id', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'moodle_course_id' => 'integer',
        'access_days' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (ElearningCourse $course) {
            if (!$course->slug) {
                $base = Str::slug($course->title) ?: 'course';
                $slug = $base;
                $n = 2;
                while (static::withTrashed()->where('slug', $slug)->whereKeyNot($course->id)->exists()) {
                    $slug = $base . '-' . $n++;
                }
                $course->slug = $slug;
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(ElearningOrder::class);
    }

    public function accessLabel(): string
    {
        return $this->access_days ? "{$this->access_days} days access" : 'Lifetime access';
    }

    public function coverUrl(): ?string
    {
        if (!$this->cover_image) {
            return null;
        }
        return Str::startsWith($this->cover_image, ['http://', 'https://'])
            ? $this->cover_image
            : asset('storage/' . ltrim($this->cover_image, '/'));
    }
}
