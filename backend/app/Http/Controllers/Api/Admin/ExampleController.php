<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Example;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// 예문 검수 — 사람이 확인한 예문만 앱에 나간다(CLAUDE.md "규칙 먼저, AI는 위에").
class ExampleController extends Controller
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', 'draft');
        $page = Example::with(['term:id,text,language', 'reviewer:id,name'])
            ->when(array_key_exists($status, Example::STATUSES), fn ($q) => $q->where('review_status', $status))
            ->latest('id')->paginate(30);

        return response()->json($this->paginated($page));
    }

    public function approve(Request $request, Example $example): JsonResponse
    {
        $example->update(['review_status' => 'reviewed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        \App\Support\Audit::log('example.approved', $example, null, ['text' => $example->text]);

        return response()->json(['message' => '검수 완료로 바꿨습니다.']);
    }
}
