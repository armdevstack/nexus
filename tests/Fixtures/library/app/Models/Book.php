<?php

namespace App\Models;

use App\Models\Concerns\HasPublicationDate;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Book extends Model
{
    use HasPublicationDate;

    protected $fillable = ['title', 'subtitle', 'isbn', 'summary', 'published_on', 'pages'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    protected function isbn(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => strtoupper($value),
            set: fn (string $value) => str_replace('-', '', $value),
        );
    }

    protected function subtitle(): Attribute
    {
        return Attribute::make(get: $this->titleCase(...));
    }

    public function getSummaryAttribute($value)
    {
        return $value === null ? null : Str::limit($value, 200);
    }

    protected function pages(): Attribute
    {
        return Attribute::get(fn (int $value) => max($value, 1));
    }

    private function titleCase(?string $value): ?string
    {
        return $value === null ? null : Str::title($value);
    }
}
