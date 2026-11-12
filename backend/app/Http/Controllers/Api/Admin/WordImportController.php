<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\StudySet;
use App\Models\WordImport;
use App\Services\WordImporter;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** CSV 일괄 등록(18.2) — 템플릿 다운로드 → 업로드 → 검사·미리보기 → 오류 행 수정 → 정상 행만 등록 / 전체 취소 */
class WordImportController extends Controller
{
    use Paginates;

    public function template(): Response
    {
        return response(WordImporter::template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="studycard_words_template.csv"',
        ]);
    }

    public function index(): JsonResponse
    {
        $page = WordImport::latest('id')->select(['id', 'filename', 'status', 'error', 'total_rows', 'valid_rows', 'invalid_rows', 'created_count', 'updated_count', 'duplicate_policy', 'created_at', 'committed_at'])->paginate(20);

        return response()->json($this->paginated($page, fn (WordImport $i) => $i->only(['id', 'filename', 'status', 'error', 'total_rows', 'valid_rows', 'invalid_rows', 'created_count', 'updated_count', 'duplicate_policy', 'created_at', 'committed_at'])));
    }

    public function store(Request $request, WordImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'duplicate_policy' => ['nullable', Rule::in(['skip', 'update', 'error'])],
            'study_set_id' => ['nullable', 'exists:study_sets,id'],
        ], [], ['file' => 'CSV 파일']);
        $file = $request->file('file');
        if (! in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true)) {
            return response()->json(['message' => '파일 형식 오류 — CSV 파일만 올릴 수 있습니다. 엑셀은 "CSV UTF-8(쉼표로 분리)"로 저장해 주세요.'], 422);
        }
        $import = $importer->preview(
            $file->getRealPath(), $file->getClientOriginalName(),
            $data['duplicate_policy'] ?? Setting::read('csv_duplicate_policy'),
            isset($data['study_set_id']) ? StudySet::find($data['study_set_id']) : null,
            $request->user()->id,
        );
        if ($import->status === 'failed') {
            Audit::log('word.import_failed', $import, null, ['file' => $import->filename, 'error' => $import->error]);
        }

        return response()->json(['import' => $import], 201);
    }

    public function show(WordImport $import): JsonResponse
    {
        return response()->json(['import' => $import]);
    }

    /** 미리보기에서 오류 행을 고쳐 다시 검사 */
    public function updateRows(Request $request, WordImport $import, WordImporter $importer): JsonResponse
    {
        abort_unless($import->status === 'previewed', 422, '이미 처리된 가져오기입니다.');
        $data = $request->validate(['rows' => ['required', 'array', 'max:5000'], 'rows.*.line' => ['required', 'integer'], 'rows.*.data' => ['required', 'array']]);

        return response()->json(['import' => $importer->updateRows($import, $data['rows'])]);
    }

    /** 정상 행만 등록 */
    public function commit(WordImport $import, WordImporter $importer): JsonResponse
    {
        abort_unless($import->status === 'previewed', 422, '이미 처리된 가져오기입니다.');
        abort_if($import->valid_rows === 0, 422, '등록할 정상 행이 없습니다.');
        $import = $importer->commit($import);

        return response()->json(['import' => $import, 'message' => "새로 등록 {$import->created_count}개 · 갱신 {$import->updated_count}개 — 검수대기로 들어갔습니다."]);
    }

    /** 전체 취소 */
    public function cancel(WordImport $import): JsonResponse
    {
        abort_unless($import->status === 'previewed', 422, '이미 처리된 가져오기입니다.');
        $import->update(['status' => 'cancelled']);

        return response()->json(['message' => '가져오기를 취소했습니다. 아무것도 등록되지 않았습니다.']);
    }
}
