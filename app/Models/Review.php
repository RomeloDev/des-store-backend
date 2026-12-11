<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id',
    'content',
    'rating',
    'reviewer_name',
    'reviewer_email',
])]
class Review extends Model
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'content' => 'string',
            'rating' => 'integer',
            'reviewer_name' => 'string',
            'reviewer_email' => 'string',
        ];
    }
}
