<?php

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Models\Role;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = Role::query()
            ->with('permissions:id,code,module,description')
            ->withCount('users')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $roles]);
    }
}
