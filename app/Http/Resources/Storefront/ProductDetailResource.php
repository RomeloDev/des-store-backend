<?php

namespace App\Http\Resources\Storefront;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $centavos = $this->price_centavos;
        $current = $this->price_centavos;
        $previous = $this->compare_at_price_centavos;
        $onSale = $previous !== null && $previous > $current;

        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'kind' => $this->kind,
            'sku' => $this->sku,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'specifications' => $this->specifications ?? [],
            'price' => [
                'amount' => sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100),
                'compare_at_amount' => $onSale
                        ? sprintf('%d.%02d', intdiv($previous, 100), $previous % 100) : null,
                'on_sale' => $onSale,
                'currency' => 'PHP',
            ],
            'brand' => [
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ],
            'category' => [
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ],
            'images' => $this->images->map(fn ($image): array => [
                'path' => $image->path,
                'alt_text' => $image->alt_text,
            ])->all(),
            'branch_inventory' => $this->inventoryRows->map(fn ($row): array => [
                'branch' => [
                    'name' => $row->branch->name,
                    'slug' => $row->branch->slug,
                ],
                'quantity' => $row->quantity,
                'availability' => $row->quantity > 0 ? 'in_stock' : 'out_of_stock',
            ])->all(),
        ];
    }
}
