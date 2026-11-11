<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    use Paginates;

    public function __invoke(Request $request): JsonResponse
    {
        $page = AuditLog::query()
            ->when($request->query('action'), fn ($q, $v) => $q->where('action', 'like', "{$v}%"))
            ->latest('id')->paginate(50);

        return response()->json($this->paginated($page));
    }
}
