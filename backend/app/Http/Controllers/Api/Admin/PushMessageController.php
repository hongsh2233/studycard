<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\PushMessage;
use App\Models\Word;
use App\Services\Push\PushDispatcher;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** 알림/공지 · 푸시(21.2) — 대상 지정 · 예약. 예약 시간이 되면 스케줄러(push:dispatch)가 보낸다. */
class PushMessageController extends Controller
{
    use Paginates;

    public function index(): JsonResponse
    {
        return response()->json($this->paginated(PushMessage::latest('id')->paginate(30)) + ['driver' => class_basename(app(\App\Services\Push\PushSender::class))]);
    }

    /** 대상 인원 미리보기 */
    public function preview(Request $request, PushDispatcher $dispatcher): JsonResponse
    {
        $data = $request->validate(['target' => ['required', Rule::in(array_keys(PushMessage::TARGETS))], 'target_value' => ['nullable', 'string', 'max:120']]);

        return response()->json(['recipients' => $dispatcher->recipients($data['target'], $data['target_value'] ?? null)->count()]);
    }

    public function store(Request $request, PushDispatcher $dispatcher): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:500'],
            'target' => ['required', Rule::in(array_keys(PushMessage::TARGETS))],
            'target_value' => [Rule::requiredIf(fn () => in_array($request->input('target'), ['member', 'level'], true)), 'nullable', 'string', 'max:120'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
        ], [], ['title' => '제목', 'body' => '내용', 'target_value' => '대상 값', 'scheduled_at' => '예약 시간']);
        if ($data['target'] === 'level' && ! in_array($data['target_value'], Word::CEFR, true)) {
            return response()->json(['message' => '레벨은 A1~C2 중 하나입니다.'], 422);
        }

        $message = PushMessage::create($data + ['status' => 'scheduled', 'user_id' => $request->user()->id]);
        if (! $message->scheduled_at) {
            $dispatcher->send($message);
        }
        Audit::log('push.created', $message, null, $message->only(['title', 'target', 'target_value', 'scheduled_at', 'status']));

        return response()->json(['push' => $message->fresh(), 'message' => $message->scheduled_at ? '예약했습니다.' : "보냈습니다({$message->fresh()->recipient_count}명)."], 201);
    }

    public function cancel(PushMessage $push): JsonResponse
    {
        abort_unless($push->status === 'scheduled', 422, '예약 상태만 취소할 수 있습니다.');
        $push->update(['status' => 'cancelled']);
        Audit::log('push.cancelled', $push, null, ['title' => $push->title]);

        return response()->json(['message' => '예약을 취소했습니다.']);
    }
}
