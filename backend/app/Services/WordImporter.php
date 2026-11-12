<?php

namespace App\Services;

use App\Models\Category;
use App\Models\StudySet;
use App\Models\Word;
use App\Models\WordImport;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * CSV 일괄 등록(설계서 18.2) — 템플릿 → 업로드 → validation → 미리보기 → 오류 행 수정 → 정상 행만 등록 또는 전체 취소.
 * 템플릿 열: word,partOfSpeech,meaningKo,definitionEn,exampleEn,exampleKo,level,category
 * 오류 유형: 필수값 누락 · 중복 단어 · 존재하지 않는 카테고리 · 잘못된 레벨 · 과도한 문자열 길이 (+ 파일 형식·UTF-8 인코딩)
 * 등록된 단어는 검수대기(REVIEW) — 검수 후 게시(28장 신규 콘텐츠 흐름).
 */
class WordImporter
{
    public const HEADER = ['word', 'partOfSpeech', 'meaningKo', 'definitionEn', 'exampleEn', 'exampleKo', 'level', 'category'];

    private const COLUMNS = [
        'word' => ['word', '단어', 120], 'partOfSpeech' => ['part_of_speech', '품사', 40], 'meaningKo' => ['meaning_ko', '한국어 뜻', 255],
        'definitionEn' => ['definition_en', '영영 정의', 1000], 'exampleEn' => ['example_en', '영문 예문', 1000], 'exampleKo' => ['example_ko', '예문 해석', 1000],
        'level' => ['level', 'CEFR', 4], 'category' => ['category', '카테고리', 40],
    ];

    public const MAX_ROWS = 5000;

    public static function template(): string
    {
        return "\xEF\xBB\xBF".implode(',', self::HEADER)."\n"
            ."abandon,verb,버리다 · 포기하다,to leave something completely,He had to abandon the car.,그는 차를 버려야 했다.,A2,생활\n";
    }

    /** 파일을 읽어 미리보기(WordImport) 만들기 — 아직 아무것도 등록하지 않는다 */
    public function preview(string $path, string $filename, string $policy, ?StudySet $set, ?int $userId): WordImport
    {
        $import = new WordImport(['user_id' => $userId, 'filename' => $filename, 'duplicate_policy' => $policy, 'study_set_id' => $set?->id, 'rows' => []]);
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);

        if (! mb_check_encoding($raw, 'UTF-8')) {
            return $this->fail($import, 'UTF-8 인코딩이 아닙니다. 엑셀에서 "CSV UTF-8(쉼표로 분리)"로 다시 저장해 주세요.');
        }
        $lines = $this->parse($raw);
        $header = array_map(fn ($h) => trim((string) $h), array_shift($lines) ?? []);
        if ($missing = array_diff(self::HEADER, $header)) {
            return $this->fail($import, '파일 형식 오류 — 머리글에 '.implode(', ', $missing).' 열이 없습니다. 템플릿을 내려받아 쓰세요.');
        }
        if (count($lines) > self::MAX_ROWS) {
            return $this->fail($import, '한 번에 '.number_format(self::MAX_ROWS).'행까지 올릴 수 있습니다.');
        }

        $rows = [];
        foreach ($lines as $i => $cols) {
            if (count(array_filter($cols, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $data = [];
            foreach (self::HEADER as $col) {
                $idx = array_search($col, $header, true);
                $data[$col] = trim((string) ($cols[$idx] ?? ''));
            }
            $rows[] = ['line' => $i + 2, 'data' => $data];
        }
        $import->rows = $this->validate($rows, $policy);
        $this->count($import);
        $import->save();

        return $import;
    }

    /** 오류 행 고친 값 반영 후 다시 검사 */
    public function updateRows(WordImport $import, array $edits): WordImport
    {
        $rows = collect($import->rows)->keyBy('line');
        foreach ($edits as $edit) {
            if ($rows->has($edit['line'])) {
                $rows[$edit['line']] = ['line' => $edit['line'], 'data' => array_map(fn ($v) => trim((string) $v), array_intersect_key($edit['data'], array_flip(self::HEADER)) + $rows[$edit['line']]['data'])];
            }
        }
        $import->rows = $this->validate($rows->values()->all(), $import->duplicate_policy);
        $this->count($import);
        $import->save();

        return $import;
    }

    /** 정상 행만 등록 */
    public function commit(WordImport $import): WordImport
    {
        $categories = Category::pluck('id', 'name');
        $set = $import->study_set_id ? StudySet::find($import->study_set_id) : null;
        $sequence = $set ? (int) $set->words()->max('study_set_words.sequence') : 0;

        DB::transaction(function () use ($import, $categories, $set, &$sequence) {
            foreach ($import->rows as $row) {
                if ($row['errors'] || ($row['duplicate'] && $import->duplicate_policy === 'skip')) {
                    continue;
                }
                $d = $row['data'];
                $values = [
                    'meaning_ko' => $d['meaningKo'], 'definition_en' => $d['definitionEn'], 'example_en' => $d['exampleEn'],
                    'example_ko' => $d['exampleKo'], 'level' => strtoupper($d['level']), 'category_id' => $categories[$d['category']],
                    'status' => 'review', 'review_requested_at' => now(), 'review_note' => null,
                ];
                $word = Word::where('word', $d['word'])->where('part_of_speech', $d['partOfSpeech'])->first();
                if ($word) {
                    $word->update($values);
                    $import->updated_count++;
                } else {
                    $word = Word::create($values + ['word' => $d['word'], 'part_of_speech' => $d['partOfSpeech'], 'source' => 'csv']);
                    $import->created_count++;
                }
                if ($set && ! $set->words()->whereKey($word->id)->exists()) {
                    $set->words()->attach($word->id, ['sequence' => ++$sequence]);
                }
            }
            $import->forceFill(['status' => 'committed', 'committed_at' => now()])->save();
        });
        Audit::log('word.imported', $import, null, ['file' => $import->filename, 'created' => $import->created_count, 'updated' => $import->updated_count, 'invalid' => $import->invalid_rows]);

        return $import;
    }

    private function validate(array $rows, string $policy): array
    {
        $categories = Category::pluck('id', 'name');
        $keys = collect($rows)->map(fn ($r) => mb_strtolower($r['data']['word']).'|'.mb_strtolower($r['data']['partOfSpeech']));
        $existing = Word::whereIn('word', collect($rows)->pluck('data.word')->filter()->unique()->all())->get(['word', 'part_of_speech'])
            ->map(fn ($w) => mb_strtolower($w->word).'|'.mb_strtolower((string) $w->part_of_speech))->flip();
        $seen = [];

        return collect($rows)->map(function ($row, $i) use ($categories, $keys, $existing, $policy, &$seen) {
            $d = $row['data'];
            $errors = [];
            foreach (self::COLUMNS as $col => [, $label, $max]) {
                if ($d[$col] === '') {
                    $errors[] = "{$label} 누락";
                } elseif (mb_strlen($d[$col]) > $max) {
                    $errors[] = "{$label} 너무 김({$max}자 이하)";
                }
            }
            if ($d['level'] !== '' && ! in_array(strtoupper($d['level']), Word::CEFR, true)) {
                $errors[] = "잘못된 레벨 '{$d['level']}' (A1~C2)";
            }
            if ($d['category'] !== '' && ! $categories->has($d['category'])) {
                $errors[] = "없는 카테고리 '{$d['category']}' (카테고리 메뉴에서 먼저 만드세요)";
            }
            $key = $keys[$i];
            if (isset($seen[$key])) {
                $errors[] = "파일 안 중복({$seen[$key]}행과 같은 단어·품사)";
            }
            $seen[$key] ??= $row['line'];
            $duplicate = $existing->has($key);
            if ($duplicate && $policy === 'error') {
                $errors[] = '이미 등록된 단어(중복 처리: 오류)';
            }

            return ['line' => $row['line'], 'data' => $d, 'errors' => $errors, 'duplicate' => $duplicate];
        })->all();
    }

    private function count(WordImport $import): void
    {
        $rows = collect($import->rows);
        $import->total_rows = $rows->count();
        $import->invalid_rows = $rows->filter(fn ($r) => $r['errors'])->count();
        $import->valid_rows = $import->total_rows - $import->invalid_rows;
    }

    private function fail(WordImport $import, string $message): WordImport
    {
        $import->forceFill(['status' => 'failed', 'error' => $message])->save();

        return $import;
    }

    /** RFC 4180 CSV(따옴표 안 줄바꿈 포함) */
    private function parse(string $raw): array
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $raw);
        rewind($handle);
        $lines = [];
        while (($cols = fgetcsv($handle, escape: '')) !== false) {
            $lines[] = $cols;
        }
        fclose($handle);

        return $lines;
    }
}
