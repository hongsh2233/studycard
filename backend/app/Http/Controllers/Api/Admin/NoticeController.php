<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** 알림/공지 · 공지(21.1) — 제목 · 내용 · 시작일 · 종료일 · 팝업 여부 · 공개 상태(임시저장 / 게시 / 종료) */
class NoticeController extends Controller
{
    use Paginates;

    public function index(): JsonResponse
    {
        return response()->json($this->paginated(Notice::latest('id')->paginate(30)));
    }

    public function show(Notice $notice): JsonResponse
    {
        return response()->json(['notice' => $notice]);
    }

    public function store(Request $request): JsonResponse
    {
        $notice = Notice::create($this->validated($request));
        Audit::log('notice.created', $notice, null, $notice->only(['title', 'status']));

        return response()->json(['notice' => $notice, 'message' => '공지를 저장했습니다.'], 201);
    }

    public function update(Request $request, Notice $notice): JsonResponse
    {
        $before = $notice->only(['title', 'status', 'starts_at', 'ends_at']);
        $notice->update($this->validated($request));
        Audit::log('notice.updated', $notice, $before, $notice->only(['title', 'status', 'starts_at', 'ends_at']));

        return response()->json(['notice' => $notice, 'message' => '공지를 저장했습니다.']);
    }

    public function destroy(Notice $notice): JsonResponse
    {
        Audit::log('notice.deleted', $notice, $notice->only(['title']));
        $notice->delete();

        return response()->json(['message' => '공지를 지웠습니다.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_popup' => ['boolean'],
            'status' => ['required', Rule::in(array_keys(Notice::STATUSES))],
        ], [], ['title' => '제목', 'body' => '내용', 'ends_at' => '종료일']);
    }
}
