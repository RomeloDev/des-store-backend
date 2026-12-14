<?php

namespace App\Http\Controllers\API\V1\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            in_array('inventory.manage', $request->user()->panelPermissions(), true),
            403,
        );

        $filters = $request->validate([
            'branch_id' => ['sometimes', 'required', 'integer', 'exists:branches,id'],
        ]);

        $inventory = DB::table('branch_inventory as inventory')
            ->join('branches', 'branches.id', '=', 'inventory.branch_id')
            ->join('products', 'products.id', '=', 'inventory.product_id')
            ->select(
                'inventory.id',
                'inventory.product_id',
                'products.name as product_name',
                'inventory.branch_id',
                'branches.name as branch_name',
                'inventory.quantity',
            )
            ->orderByDesc('inventory.updated_at')
            ->orderByDesc('inventory.id')
            ->when(isset($filters['branch_id']), fn ($query) => $query->where('inventory.branch_id', $filters['branch_id']))
            ->paginate(20)
            ->appends($filters);

        return response()->json($inventory)->header('Cache-Control', 'private, no-store');
    }
}
