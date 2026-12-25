<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $bio
 * @property string $website
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Author extends Model
{
    protected $fillable = ['name', 'bio'];

    protected $attributes = ['bio' => ''];

    protected $casts = ['joined_at' => 'datetime'];

    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    public function getBioAttribute(?string $value): string
    {
        return $value ?? '';
    }

    protected function name(): Attribute
    {
        return Attribute::make(get: fn (string $value) => ucwords($value));
    }
}
