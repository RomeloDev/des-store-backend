<?php

namespace App\Http\Resources\Storefront;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductCardResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $cover = $this->images->first();
        $current = $this->price_centavos;
        $previous = $this->compare_at_price_centavos;
        $onSale = $previous !== null && $previous > $current;

        return [
            'brand' => [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ],
            'products' => [
                'id' => $this->id,
                'name' => $this->name,
                'slug' => $this->slug,
                'price' => [
                    'amount' => sprintf('%d.%02d', intdiv($this->price_centavos, 100), $this->price_centavos % 100),
                    'compare_at_amount' => $onSale
                        ? sprintf('%d.%02d', intdiv($previous, 100), $previous % 100)
                        : null,
                    'on_sale' => $onSale,
                    'currency' => 'PHP',
                ],
            ],
            'image' => $cover ? [
                'path' => $cover->path,
                'alt_text' => $cover->alt_text,
            ] : null,
        ];
    }
}
