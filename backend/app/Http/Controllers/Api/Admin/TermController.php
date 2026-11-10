<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Term;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TermController extends Controller
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $page = Term::query()
            ->with('senses')
            ->withCount(['examples', 'images', 'audios'])
            ->when($request->query('language'), fn ($q, $v) => $q->where('language', $v))
            ->when($request->query('level'), fn ($q, $v) => $q->where('level', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('text', 'like', "%{$v}%")
                ->orWhereHas('senses', fn ($s) => $s->where('meaning', 'like', "%{$v}%"))))
            ->orderBy('language')->orderBy('text')
            ->paginate(min(100, (int) $request->query('per_page', 30)));

        return response()->json($this->paginated($page, fn (Term $t) => [
            'id' => $t->id, 'language' => $t->language, 'text' => $t->text, 'reading' => $t->reading,
            'part_of_speech' => $t->part_of_speech, 'level' => $t->level, 'is_active' => $t->is_active,
            'meanings' => $t->senses->pluck('meaning'),
            'examples_count' => $t->examples_count, 'images_count' => $t->images_count, 'audios_count' => $t->audios_count,
        ]) + ['levels' => Term::whereNotNull('level')->distinct()->orderBy('level')->pluck('level')]);
    }

    public function show(Term $term): JsonResponse
    {
        return response()->json(['term' => $this->present($term)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $term = DB::transaction(function () use ($request, $data) {
            $term = Term::create($data);
            $this->syncChildren($request, $term);

            return $term;
        });

        return response()->json(['term' => $this->present($term), 'message' => '단어를 저장했습니다.'], 201);
    }

    public function update(Request $request, Term $term): JsonResponse
    {
        $data = $this->validated($request, $term);
        DB::transaction(function () use ($request, $term, $data) {
            $term->update($data);
            $this->syncChildren($request, $term);
        });

        return response()->json(['term' => $this->present($term->fresh()), 'message' => '단어를 저장했습니다.']);
    }

    public function destroy(Term $term): JsonResponse
    {
        foreach ($term->images as $image) {
            Storage::disk('public')->delete($image->path);
        }
        foreach ($term->audios as $audio) {
            Storage::disk('public')->delete($audio->path);
        }
        $term->delete();

        return response()->json(['message' => '단어를 지웠습니다.']);
    }

    private function present(Term $term): array
    {
        $term->load(['senses', 'examples', 'mnemonics', 'images', 'audios']);

        return [
            'id' => $term->id, 'language' => $term->language, 'text' => $term->text, 'reading' => $term->reading,
            'part_of_speech' => $term->part_of_speech, 'level' => $term->level, 'is_active' => $term->is_active,
            'meanings' => $term->senses->pluck('meaning'),
            'examples' => $term->examples->map->only(['id', 'text', 'translation', 'source', 'review_status']),
            'mnemonic' => $term->mnemonics->first()?->text,
            'images' => $term->images->map(fn ($i) => ['id' => $i->id, 'url' => Storage::disk('public')->url($i->path), 'license' => $i->license]),
            'audios' => $term->audios->map(fn ($a) => ['id' => $a->id, 'url' => Storage::disk('public')->url($a->path)]),
        ];
    }

    private function validated(Request $request, ?Term $term = null): array
    {
        $data = $request->validate([
            'language' => ['required', Rule::in(array_keys(Term::LANGUAGES))],
            'text' => ['required', 'string', 'max:120',
                Rule::unique('terms')->where(fn ($q) => $q->where('language', $request->input('language'))
                    ->where('part_of_speech', $request->input('part_of_speech') ?: null))->ignore($term?->id)],
            'reading' => ['nullable', 'string', 'max:160'],
            'part_of_speech' => ['nullable', 'string', 'max:40'],
            'level' => ['nullable', 'string', 'max:40'],
            'is_active' => ['nullable', 'boolean'],
            'meanings' => ['array'],
            'meanings.*' => ['nullable', 'string', 'max:255'],
            'examples' => ['array'],
            'examples.*.id' => ['nullable', 'integer'],
            'examples.*.text' => ['nullable', 'string', 'max:2000'],
            'examples.*.translation' => ['nullable', 'string', 'max:2000'],
            'mnemonic' => ['nullable', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'max:4096'],
            'image_license' => ['nullable', 'string', 'max:120'],
            'audio' => ['nullable', 'file', 'mimes:mp3,m4a,ogg,wav,aac', 'max:4096'],
            'delete_images' => ['array'],
            'delete_audios' => ['array'],
        ], [], ['text' => '단어', 'image' => '그림', 'audio' => '발음 음성']);

        return [
            'language' => $data['language'], 'text' => $data['text'], 'reading' => $data['reading'] ?? null,
            'part_of_speech' => ($data['part_of_speech'] ?? null) ?: null, 'level' => $data['level'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    /** 뜻·예문·소리 연상·그림·음성 — 한 번에 저장 */
    private function syncChildren(Request $request, Term $term): void
    {
        $term->senses()->delete();
        foreach (array_values(array_filter(array_map('trim', $request->input('meanings', [])))) as $i => $meaning) {
            $term->senses()->create(['meaning' => $meaning, 'order' => $i]);
        }

        $keep = [];
        foreach ($request->input('examples', []) as $row) {
            $text = trim($row['text'] ?? '');
            if ($text === '') {
                continue;
            }
            $values = ['text' => $text, 'translation' => trim($row['translation'] ?? '') ?: null];
            $example = ! empty($row['id']) ? $term->examples()->find($row['id']) : null;
            if ($example) {
                if ($example->text !== $text) { // 문장이 바뀌면 다시 검수 대상
                    $values += ['review_status' => 'draft', 'reviewed_by' => null, 'reviewed_at' => null];
                }
                $example->update($values);
            } else {
                $example = $term->examples()->create($values + ['source' => 'self']);
            }
            $keep[] = $example->id;
        }
        $term->examples()->whereNotIn('id', $keep)->delete();

        $term->mnemonics()->delete();
        if (($mnemonic = trim((string) $request->input('mnemonic'))) !== '') {
            $term->mnemonics()->create(['text' => $mnemonic]);
        }

        foreach ($term->images()->whereIn('id', $request->input('delete_images', []))->get() as $image) {
            Storage::disk('public')->delete($image->path);
            $image->delete();
        }
        foreach ($term->audios()->whereIn('id', $request->input('delete_audios', []))->get() as $audio) {
            Storage::disk('public')->delete($audio->path);
            $audio->delete();
        }
        if ($request->hasFile('image')) {
            $term->images()->create([
                'path' => $request->file('image')->store("terms/{$term->id}", 'public'),
                'license' => $request->input('image_license') ?: null,
            ]);
        }
        if ($request->hasFile('audio')) {
            $term->audios()->create(['language' => $term->language, 'path' => $request->file('audio')->store("audio/{$term->id}", 'public')]);
        }
    }
}
