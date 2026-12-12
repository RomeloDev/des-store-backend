<?php

namespace App\Http\Controllers\API\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CartController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $hash = $this->tokenHash($request);
        $cart = $hash === null ? null : Cart::query()
            ->where('guest_token_hash', $hash)
            ->where('expires_at', '>', now())
            ->first();

        return $this->cartResponse($cart && ! $this->orderReference($cart) ? $this->cartData($cart) : $this->emptyCartData());
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'product_slug' => ['required', 'string', 'max:255'],
            'branch_slug' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $hash = $this->tokenHash($request);
        abort_if($hash === null, 422, 'A valid guest cart token is required.');

        $product = Product::query()
            ->where('slug', $input['product_slug'])
            ->where('status', 'published')
            ->where('kind', 'appliance')
            ->firstOrFail();
        $branch = Branch::query()->where('slug', $input['branch_slug'])->where('is_active', true)->firstOrFail();

        $data = DB::transaction(function () use ($product, $branch, $hash, $input): array {
            $now = now();
            DB::table('carts')->upsert([[
                'guest_token_hash' => $hash,
                'branch_id' => $branch->id,
                'expires_at' => $now->copy()->addDays(30),
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['guest_token_hash'], ['guest_token_hash']);

            $cart = $this->lockCart($hash);
            $this->requireOpenCart($cart);

            if ((int) $cart->branch_id !== $branch->id) {
                abort_if($cart->items()->exists(), 409, 'Your cart already uses another branch.');
                $cart->branch()->associate($branch);
                $cart->save();
            }

            $item = $cart->items()->where('product_id', $product->id)->first();
            $currentQuantity = $item?->quantity ?? 0;
            $available = $this->availableStock($cart, $product);
            abort_if((int) $input['quantity'] > $available - $currentQuantity, 409, 'There is not enough stock at the selected branch.');

            $item ??= new CartItem;
            $item->product()->associate($product);
            $item->quantity = $currentQuantity + (int) $input['quantity'];
            $cart->items()->save($item);

            return $this->cartData($cart);
        }, 3);

        return $this->cartResponse($data);
    }

    public function update(Request $request, int $item): JsonResponse
    {
        $input = $request->validate(['quantity' => ['required', 'integer', 'min:1']]);

        return $this->changeCart($request, function (Cart $cart) use ($item, $input): void {
            $line = $cart->items()->with('product')->findOrFail($item);
            abort_if((int) $input['quantity'] > $this->availableStock($cart, $line->product), 409, 'There is not enough stock at the selected branch.');
            $line->quantity = (int) $input['quantity'];
            $line->save();
        });
    }

    public function destroy(Request $request, int $item): JsonResponse
    {
        return $this->changeCart($request, function (Cart $cart) use ($item): void {
            $cart->items()->findOrFail($item)->delete();
            if (! $cart->items()->exists()) {
                $cart->coupon_id = null;
                $cart->save();
            }
        });
    }

    public function applyCoupon(Request $request): JsonResponse
    {
        $input = $request->validate(['code' => ['required', 'string', 'max:40']]);

        return $this->changeCart($request, function (Cart $cart) use ($input): void {
            abort_unless($cart->items()->exists(), 409, 'Add an appliance before applying a coupon.');
            $coupon = DB::table('coupons')->where('code', strtoupper(trim($input['code'])))->where('is_active', true)->first();
            abort_unless($coupon, 422, 'That coupon is unavailable.');
            $cart->coupon_id = $coupon->id;
            $cart->save();
        });
    }

    public function removeCoupon(Request $request): JsonResponse
    {
        return $this->changeCart($request, function (Cart $cart): void {
            $cart->coupon_id = null;
            $cart->save();
        });
    }

    public function checkout(Request $request): JsonResponse
    {
        $input = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'delivery_address' => ['required', 'string', 'max:1000'],
            'quote' => ['required', 'string', 'size:64'],
        ]);

        $data = DB::transaction(function () use ($request, $input): array {
            $cart = $this->lockCart($this->tokenHash($request));
            $existing = $this->orderReference($cart);
            if ($existing) {
                return ['reference' => $existing];
            }

            $this->requireOpenCart($cart);
            $data = $this->cartData($cart);
            abort_unless($data['can_checkout'], 409, 'Some items are unavailable. Review your cart before checking out.');
            abort_unless(hash_equals($data['quote'], $input['quote']), 409, 'Your cart total or contents changed. Review your cart and try again.');

            foreach (collect($data['items'])->sortBy('product_id') as $item) {
                $changed = DB::table('branch_inventory')
                    ->where('branch_id', $cart->branch_id)
                    ->where('product_id', $item['product_id'])
                    ->where('quantity', '>=', $item['quantity'])
                    ->decrement('quantity', $item['quantity'], ['updated_at' => now()]);
                abort_unless($changed === 1, 409, 'Stock changed. Review your cart and try again.');
            }

            $reference = (string) Str::ulid();
            DB::table('orders')->insert([
                'cart_id' => $cart->id,
                'branch_id' => $cart->branch_id,
                'reference' => $reference,
                'customer_name' => $input['customer_name'],
                'phone' => $input['phone'],
                'delivery_address' => $input['delivery_address'],
                'items' => json_encode($data['items'], JSON_THROW_ON_ERROR),
                'coupon_code' => $data['coupon']['code'] ?? null,
                'subtotal_centavos' => $data['subtotal_centavos'],
                'discount_centavos' => $data['discount_centavos'],
                'total_centavos' => $data['total_centavos'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $cart->items()->delete();

            return ['reference' => $reference];
        }, 3);

        return $this->cartResponse($data);
    }

    private function changeCart(Request $request, callable $change): JsonResponse
    {
        $data = DB::transaction(function () use ($request, $change): array {
            $cart = $this->lockCart($this->tokenHash($request));
            $this->requireOpenCart($cart);
            $change($cart);

            return $this->cartData($cart);
        }, 3);

        return $this->cartResponse($data);
    }

    private function tokenHash(Request $request): ?string
    {
        $token = $request->header('X-Guest-Cart-Token');

        return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1
            ? hash('sha256', $token)
            : null;
    }

    private function lockCart(?string $hash): Cart
    {
        abort_if($hash === null, 410, 'This guest cart is unavailable.');
        // Acquire the write lock before reading cart state, including on SQLite.
        DB::table('carts')->where('guest_token_hash', $hash)->update(['guest_token_hash' => $hash]);

        return Cart::query()->where('guest_token_hash', $hash)->lockForUpdate()->firstOrFail();
    }

    private function requireOpenCart(Cart $cart): void
    {
        abort_if($cart->expires_at->isPast() || $this->orderReference($cart), 410, 'This guest cart is no longer open.');
    }

    private function orderReference(Cart $cart): ?string
    {
        return DB::table('orders')->where('cart_id', $cart->id)->value('reference');
    }

    private function availableStock(Cart $cart, Product $product): int
    {
        if (! $cart->branch->is_active || $product->status !== 'published' || $product->kind !== 'appliance') {
            return 0;
        }

        return (int) $product->inventoryRows()->where('branch_id', $cart->branch_id)->value('quantity');
    }

    private function cartData(Cart $cart): array
    {
        $lines = $cart->items()->with('product.images')->orderBy('id')->get();
        if ($lines->isEmpty()) {
            return $this->emptyCartData();
        }

        $branch = $cart->branch;
        $stock = DB::table('branch_inventory')->where('branch_id', $branch->id)
            ->whereIn('product_id', $lines->pluck('product_id'))->pluck('quantity', 'product_id');

        $items = $lines->map(function (CartItem $line) use ($branch, $stock): array {
            $product = $line->product;
            $available = $branch->is_active && $product->status === 'published' && $product->kind === 'appliance'
                ? (int) ($stock[$product->id] ?? 0)
                : 0;

            return [
                'id' => $line->id,
                'product_id' => $product->id,
                'product_slug' => $product->slug,
                'name' => $product->name,
                'image_path' => $product->images->first()?->path,
                'quantity' => $line->quantity,
                'available_quantity' => $available,
                'unit_price_centavos' => $product->price_centavos,
                'subtotal_centavos' => $line->quantity * $product->price_centavos,
            ];
        });

        $subtotal = $items->sum('subtotal_centavos');
        $coupon = $cart->coupon_id ? DB::table('coupons')->where('id', $cart->coupon_id)->where('is_active', true)->first() : null;
        $discount = $coupon ? min($subtotal, (int) $coupon->amount_centavos) : 0;

        return [
            'branch' => ['name' => $branch->name, 'slug' => $branch->slug],
            'items' => $items,
            'item_count' => $items->sum('quantity'),
            'subtotal_centavos' => $subtotal,
            'coupon' => $coupon ? ['code' => $coupon->code] : null,
            'discount_centavos' => $discount,
            'total_centavos' => $subtotal - $discount,
            'can_checkout' => $items->every(fn (array $item): bool => $item['quantity'] <= $item['available_quantity']),
            'quote' => hash('sha256', json_encode([
                $branch->id,
                $items->map(fn (array $item): array => [$item['id'], $item['quantity'], $item['unit_price_centavos']])->all(),
                $coupon?->code,
                $discount,
            ], JSON_THROW_ON_ERROR)),
        ];
    }

    private function emptyCartData(): array
    {
        return [
            'branch' => null, 'items' => [], 'item_count' => 0, 'subtotal_centavos' => 0,
            'coupon' => null, 'discount_centavos' => 0, 'total_centavos' => 0, 'can_checkout' => false, 'quote' => null,
        ];
    }

    private function cartResponse(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
