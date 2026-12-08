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

        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'specifications' => $this->specifications ?? [],
            'price' => [
                'amount' => sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100),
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
