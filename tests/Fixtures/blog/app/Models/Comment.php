<?php

namespace App\Models;

class Comment extends BaseModel
{
    public function excerpt(): string
    {
        return mb_substr((string) $this->body, 0, 50);
    }
}
