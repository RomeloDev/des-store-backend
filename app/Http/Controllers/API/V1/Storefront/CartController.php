<?php

namespace App\Http\Controllers\API\V1\Storefront;

use App\Models\Product;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CartItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'product_slug' => ['required', 'string', 'max:255'],
            'branch_slug' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $token = $request->header('X-Guest-Cart-Token');
        abort_unless(
            is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1,
            422,
            'A valid guest cart token is required.',
        );

        $product = Product::query()
            ->where('slug', $input['product_slug'])
            ->where('status', 'published')
            ->where('kind', 'appliance')
            ->firstOrFail();

        $branch = Branch::query()
            ->where('slug', $input['branch_slug'])
            ->where('is_active', true)
            ->firstOrFail();

        $tokenHash = hash('sha256', $token);
        $quantityToAdd = (int) $input['quantity'];

        $data = DB::transaction(function () use ($product, $branch, $tokenHash, $quantityToAdd) {
            $now = now();

            DB::table('carts')->upsert(
                [[
                    'guest_token_hash' => $tokenHash,
                    'branch_id' => $branch->id,
                    'expires_at' => $now->copy()->addDays(30),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['guest_token_hash'],
                ['guest_token_hash'],
            );

            $cart = Cart::query()
                ->where('guest_token_hash', $tokenHash)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($cart->expires_at->isPast(), 410, 'This guest cart has expired.');

            if ((int) $cart->branch_id !== $branch->id) {
                abort_if($cart->items()->exists(), 409, 'Your cart already uses another branch.');

                $cart->branch()->associate($branch);
                $cart->save();
            }

            $inventory = $product->inventoryRows()
                ->where('branch_id', $branch->id)
                ->first();

            $item = $cart->items()->where('product_id', $product->id)->first();
            $currentQuantity = $item?->quantity ?? 0;
            $available = $inventory?->quantity ?? 0;

            abort_if(
                $quantityToAdd > $available - $currentQuantity,
                409,
                'There is not enough stock at the selected branch.',
            );

            $item ??= new CartItem;
            $item->product()->associate($product);
            $item->quantity = $currentQuantity + $quantityToAdd;
            $cart->items()->save($item);

            $items = $cart->items()->with('product.images')->get()->map(
                fn (CartItem $line): array => [
                    'id' => $line->id,
                    'product_slug' => $line->product->slug,
                    'name' => $line->product->name,
                    'image_path' => $line->product->images->first()?->path,
                    'quantity' => $line->quantity,
                    'unit_price_centavos' => $line->product->price_centavos,
                    'subtotal_centavos' => $line->quantity * $line->product->price_centavos,
                ],
            );

            return [
                'branch' => ['name' => $branch->name, 'slug' => $branch->slug],
                'items' => $items,
                'item_count' => $items->sum('quantity'),
                'subtotal_centavos' => $items->sum('subtotal_centavos'),
            ];
        }, 3);

        return response()->json(['data' => $data]);
    }
}
