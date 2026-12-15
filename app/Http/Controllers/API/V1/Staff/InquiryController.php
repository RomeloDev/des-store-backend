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

    public function updateStatus(Request $request, string $inquiry): JsonResponse
    {
        abort_unless(
            in_array('inquiries.update', $request->user()->panelPermissions(), true),
            403,
        );

        $input = $request->validate([
            'status' => ['required', 'string', 'in:contacted,closed'],
        ]);

        $target = $input['status'];
        $allowedFrom = $target === 'contacted' ? ['new'] : ['new', 'contacted'];
        $id = filter_var($inquiry, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        $row = DB::table('inquiries')->where('id', $id);

        $updated = (clone $row)->whereIn('status', $allowedFrom)->update([
            'status' => $target,
            'updated_at' => now(),
        ]);

        if ($updated === 0) {
            $currentStatus = $row->value('status');
            abort_if($currentStatus === null, 404);
            abort_unless($currentStatus === $target, 409, 'This status change is no longer allowed.');
        }

        return response()->json([
            'data' => ['id' => $id, 'status' => $target],
        ])->header('Cache-Control', 'private, no-store');
    }
}
