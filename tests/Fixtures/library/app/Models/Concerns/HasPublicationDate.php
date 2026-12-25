<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Carbon;

trait HasPublicationDate
{
    protected function publishedOn(): Attribute
    {
        return Attribute::make(get: fn (string $value) => Carbon::parse($value));
    }

    public function isPublished(): bool
    {
        return $this->published_on !== null && $this->published_on->isPast();
    }
}
