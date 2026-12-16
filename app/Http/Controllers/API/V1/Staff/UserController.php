<?php

namespace App\Http\Controllers\API\V1\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            in_array('users.manage', $request->user()->panelPermissions(), true),
            403,
        );

        $filter = $request->validate([
            'role' => ['sometimes', 'required', 'string', 'in:admin,staff,content_creator'],
        ]);

        $role = $filter['role'] ?? null;

        $users = DB::table('users')
            ->select('id', 'name', 'email', 'role', 'created_at')
            ->when($role !== null, fn ($query) => $query->where('role', $role))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->appends($filter);

        return response()->json($users)->header('Cache-Control', 'private, no-store');
    }
}
