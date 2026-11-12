<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateWordJob;
use App\Models\AiJob;
use App\Models\AiJobItem;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** AI 대량 생성(18.4) — 단어 목록 → job queue. 관리자는 실패 건만 재시도(Acceptance 10). */
class AiJobController extends Controller
{
    use Paginates;

    public function index(): JsonResponse
    {
        $page = AiJob::with('user:id,name')->withCount([
            'items as queued' => fn ($q) => $q->whereIn('status', ['queued', 'generating']),
            'items as review_required' => fn ($q) => $q->where('status', 'review_required'),
            'items as completed' => fn ($q) => $q->where('status', 'completed'),
            'items as failed' => fn ($q) => $q->where('status', 'failed'),
        ])->latest('id')->paginate(20);

        return response()->json($this->paginated($page));
    }

    public function show(AiJob $aiJob): JsonResponse
    {
        return response()->json(['job' => $aiJob->load('user:id,name'), 'items' => $aiJob->items()->with('word:id,word,status')->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'words' => ['required', 'string', 'max:20000'],
            'study_set_id' => ['nullable', 'exists:study_sets,id'],
        ], [], ['words' => '단어 목록']);
        $words = collect(preg_split('/[\r\n,]+/', $data['words']))->map(fn ($w) => trim($w))->filter()->unique(fn ($w) => mb_strtolower($w))->values();
        if ($words->isEmpty() || $words->count() > 500) {
            return response()->json(['message' => '단어를 1~500개 넣어 주세요(줄바꿈 또는 쉼표로 구분).'], 422);
        }
        if ($long = $words->first(fn ($w) => mb_strlen($w) > 120)) {
            return response()->json(['message' => "너무 긴 단어: {$long}"], 422);
        }

        $job = AiJob::create(['user_id' => $request->user()->id, 'study_set_id' => $data['study_set_id'] ?? null, 'total' => $words->count()]);
        foreach ($words as $w) {
            GenerateWordJob::dispatch($job->items()->create(['input' => $w])->id);
        }
        Audit::log('ai_job.created', $job, null, ['total' => $job->total]);

        return response()->json(['job' => $job, 'message' => "{$job->total}개 단어를 생성 대기열에 넣었습니다."], 201);
    }

    /** 실패 건만 재시도 */
    public function retry(AiJob $aiJob): JsonResponse
    {
        $failed = $aiJob->items()->where('status', 'failed')->get();
        foreach ($failed as $item) {
            $item->update(['status' => 'queued', 'error' => null]);
            GenerateWordJob::dispatch($item->id);
        }
        Audit::log('ai_job.retried', $aiJob, null, ['count' => $failed->count()]);

        return response()->json(['message' => "실패 {$failed->count()}건을 다시 대기열에 넣었습니다."]);
    }

    public function retryItem(AiJobItem $item): JsonResponse
    {
        abort_unless($item->status === 'failed', 422, '실패한 항목만 재시도할 수 있습니다.');
        $item->update(['status' => 'queued', 'error' => null]);
        GenerateWordJob::dispatch($item->id);

        return response()->json(['message' => "'{$item->input}' 재시도를 대기열에 넣었습니다."]);
    }
}
