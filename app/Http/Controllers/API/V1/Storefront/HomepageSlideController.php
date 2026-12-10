<?php

namespace App\Http\Controllers\API\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\Storefront\HomepageSlideResource;
use App\Models\HomepageSlide;
use Illuminate\Http\JsonResponse;

class HomepageSlideController extends Controller
{
    public function index(): JsonResponse
    {
        $slides = HomepageSlide::query()
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('slot');

        return response()->json([
            'data' => [
                'wide' => HomepageSlideResource::collection($slides->get('wide', collect())),
                'square' => HomepageSlideResource::collection($slides->get('square', collect())),
            ],
        ]);
    }
}
