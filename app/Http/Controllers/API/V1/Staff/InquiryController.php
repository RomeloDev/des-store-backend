<?php

namespace App\Http\Controllers\API\V1\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InquiryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            in_array('inquiries.view', $request->user()->panelPermissions(), true),
            403,
        );

        $query = DB::table('inquiries')
            ->join('products', 'inquiries.product_id', '=', 'products.id')
            ->select(
                'inquiries.id',
                'inquiries.customer_name',
                'inquiries.customer_email',
                'inquiries.customer_phone',
                'inquiries.status',
                'inquiries.message',
                'inquiries.created_at',
                'products.name as product_name',
                'products.slug as product_slug'
            )
            ->orderByDesc('inquiries.created_at')
            ->orderByDesc('inquiries.id')
            ->paginate(20);

        return response()->json($query)->header('Cache-Control', 'private, no-store');
    }
}
