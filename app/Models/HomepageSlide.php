<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'slot',
    'title',
    'image_path',
    'alt_text',
    'link_url',
    'sort_order',
    'is_published',
])]
class HomepageSlide extends Model
{
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }
}
