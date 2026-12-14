<?php

namespace App\Http\Controllers\API\V1\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            in_array('orders.view', $request->user()->panelPermissions(), true),
            403,
        );

        $filters = $request->validate([
            'status' => ['sometimes', 'required', 'string', 'in:pending,fulfilled,canceled'],
        ]);

        $status = $filters['status'] ?? null;

        $orders = DB::table('orders')
            ->join('branches', 'branches.id', '=', 'orders.branch_id')
            ->select(
                'orders.reference',
                'branches.name as branch_name',
                'orders.status',
                'orders.total_centavos',
                'orders.created_at',
            )
            ->orderByDesc('orders.created_at')
            ->orderByDesc('orders.id')
            ->when($status !== null, fn ($query) => $query->where('orders.status', $status))
            ->paginate(20)
            ->appends($filters);

        return response()->json($orders)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        abort_unless(
            in_array('orders.view', $request->user()->panelPermissions(), true),
            403,
        );

        $order = DB::table('orders')
            ->join('branches', 'branches.id', '=', 'orders.branch_id')
            ->where('orders.reference', $reference)
            ->select('orders.reference', 'orders.status', 'branches.name as branch_name')
            ->addSelect('orders.customer_name', 'orders.phone', 'orders.delivery_address', 'orders.items')
            ->first();

        abort_if($order === null, 404);

        $order->items = array_map(
            static fn (array $item): array => [
                'name' => $item['name'],
                'quantity' => $item['quantity'],
                'unit_price_centavos' => $item['unit_price_centavos'],
                'subtotal_centavos' => $item['subtotal_centavos'],
            ],
            json_decode($order->items, true, 512, JSON_THROW_ON_ERROR),
        );

        return response()->json(['data' => $order])->header('Cache-Control', 'private, no-store');
    }

    public function updateStatus(Request $request, string $reference): JsonResponse
    {
        abort_unless(
            in_array('orders.update', $request->user()->panelPermissions(), true),
            403,
        );

        $input = $request->validate(['status' => ['required', 'in:fulfilled,canceled']]);
        $status = $input['status'];

        DB::transaction(function () use ($reference, $status): void {
            $order = DB::table('orders')->where('reference', $reference);
            $updated = (clone $order)->where('status', 'pending')->update([
                'status' => $status,
                'updated_at' => now(),
            ]);

            if ($updated === 0) {
                $currentStatus = $order->value('status');
                abort_if($currentStatus === null, 404);
                abort_unless($currentStatus === $status, 409);

                return;
            }

            if ($status === 'canceled') {
                $saved = $order->first(['branch_id', 'items']);
                $items = json_decode($saved->items, true, 512, JSON_THROW_ON_ERROR);

                foreach (collect($items)->sortBy('product_id') as $item) {
                    $restored = DB::table('branch_inventory')
                        ->where('branch_id', $saved->branch_id)
                        ->where('product_id', $item['product_id'])
                        ->increment('quantity', $item['quantity'], ['updated_at' => now()]);

                    abort_unless($restored === 1, 409, 'Could not restore branch inventory.');
                }
            }
        }, 3);

        return response()->json([
            'data' => ['reference' => $reference, 'status' => $status],
        ])->header('Cache-Control', 'private, no-store');
    }
}
