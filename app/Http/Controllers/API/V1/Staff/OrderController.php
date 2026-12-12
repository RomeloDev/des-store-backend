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
            ->paginate(20);

        return response()->json($orders)->header('Cache-Control', 'private, no-store');
    }
}
