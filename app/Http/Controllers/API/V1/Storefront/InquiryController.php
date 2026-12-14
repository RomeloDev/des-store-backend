<?php

namespace App\Http\Controllers\API\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InquiryController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'product_slug' => ['required', 'string', 'max:255'],
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_email' => ['required_without:customer_phone', 'nullable', 'email', 'max:100'],
            'customer_phone' => ['required_without:customer_email', 'nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $product = Product::query()
            ->where('slug', $input['product_slug'])
            ->where('status', 'published')
            ->whereIn('kind', ['motorcycle', 'bajaj'])
            ->firstOrFail();

        $inquiryId = DB::table('inquiries')->insertGetId([
            'product_id' => $product->id,
            'customer_name' => $input['customer_name'],
            'customer_email' => $input['customer_email'] ?? null,
            'customer_phone' => $input['customer_phone'] ?? null,
            'message' => $input['message'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'data' => ['id' => $inquiryId],
        ], 201);
    }
}
