<?php

namespace App\Support;

use App\Models\StudySet;
use App\Models\Term;
use Illuminate\Support\Facades\DB;

/**
 * 단어 CSV 가져오기 — 관리자 화면 업로드와 `terms:import` 명령이 같이 쓴다.
 * 열: language,text,reading,part_of_speech,level,category,meanings,definition,example,example_translation (status는 선택 — 기본 review)
 * (meanings는 `;`로 여러 개, 첫 줄은 머리글). 같은 언어·단어·품사는 덮어쓴다.
 */
class TermImporter
{
    public const HEADER = ['language', 'text', 'reading', 'part_of_speech', 'level', 'category', 'meanings', 'definition', 'example', 'example_translation'];

    /** @return array{created:int, updated:int, skipped:int, errors:list<string>} */
    public function import(string $path, ?StudySet $deck = null): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $handle = fopen($path, 'r');
        if (! $handle) {
            $result['errors'][] = '파일을 열 수 없습니다.';

            return $result;
        }

        $header = fgetcsv($handle, escape: '');
        if ($header) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]); // 엑셀 BOM
            $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);
        }
        if (! $header || array_diff(['language', 'text', 'meanings'], $header)) {
            fclose($handle);
            $result['errors'][] = '머리글에 language, text, meanings 열이 있어야 합니다.';

            return $result;
        }

        $line = 1;
        $order = $deck ? (int) $deck->terms()->max('study_set_term.order') : 0;
        DB::transaction(function () use ($handle, $header, $deck, &$result, &$line, &$order) {
            while (($cols = fgetcsv($handle, escape: '')) !== false) {
                $line++;
                if ($cols === [null] || count(array_filter($cols, fn ($c) => trim((string) $c) !== '')) === 0) {
                    continue;
                }
                $row = array_combine($header, array_pad(array_slice($cols, 0, count($header)), count($header), ''));
                $row = array_map(fn ($v) => trim((string) $v), $row);

                if (! array_key_exists($row['language'], Term::LANGUAGES) || $row['text'] === '' || $row['meanings'] === '') {
                    $result['skipped']++;
                    $result['errors'][] = "{$line}행: 언어(en/ja/zh)·단어·뜻이 필요합니다.";

                    continue;
                }

                $pos = ($row['part_of_speech'] ?? '') ?: null;
                $term = Term::where('language', $row['language'])->where('text', $row['text'])->where('part_of_speech', $pos)->first();
                $values = [
                    'reading' => ($row['reading'] ?? '') ?: null, 'level' => ($row['level'] ?? '') ?: null,
                    'category' => ($row['category'] ?? '') ?: null, 'definition' => ($row['definition'] ?? '') ?: null,
                ];
                if ($term) {
                    $term->update($values);
                    $result['updated']++;
                } else {
                    $term = Term::create($values + ['language' => $row['language'], 'text' => $row['text'], 'part_of_speech' => $pos, 'source' => 'csv',
                        'status' => in_array($row['status'] ?? '', ['draft', 'review', 'published'], true) ? $row['status'] : 'review']);
                    $result['created']++;
                }

                $term->senses()->delete();
                foreach (array_values(array_filter(array_map('trim', explode(';', $row['meanings'])))) as $i => $meaning) {
                    $term->senses()->create(['meaning' => $meaning, 'order' => $i]);
                }

                $example = $row['example'] ?? '';
                if ($example !== '' && ! $term->examples()->where('text', $example)->exists()) {
                    $term->examples()->create([
                        'text' => $example,
                        'translation' => ($row['example_translation'] ?? '') ?: null,
                        'source' => 'self',
                    ]);
                }

                if ($deck && ! $deck->terms()->whereKey($term->id)->exists()) {
                    $deck->terms()->attach($term->id, ['order' => ++$order]);
                }
            }
        });
        fclose($handle);

        return $result;
    }
}
