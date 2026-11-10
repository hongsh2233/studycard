<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Deck;
use App\Models\Term;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeckController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Deck::withCount('terms')->orderBy('language')->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function show(Request $request, Deck $deck): JsonResponse
    {
        $deck->load('terms.senses');
        $candidates = [];
        if ($q = trim((string) $request->query('q'))) {
            $candidates = Term::with('senses')->where('language', $deck->language)
                ->whereNotIn('id', $deck->terms->pluck('id'))
                ->where('text', 'like', "%{$q}%")->orderBy('text')->limit(20)->get()
                ->map(fn ($t) => ['id' => $t->id, 'text' => $t->text, 'meanings' => $t->senses->pluck('meaning')]);
        }

        return response()->json([
            'deck' => $deck->only(['id', 'language', 'name', 'kind', 'description', 'is_active', 'sort_order']),
            'terms' => $deck->terms->map(fn ($t) => ['id' => $t->id, 'text' => $t->text, 'meanings' => $t->senses->pluck('meaning')]),
            'candidates' => $candidates,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $deck = Deck::create($this->validated($request));

        return response()->json(['deck' => $deck, 'message' => '단어장을 만들었습니다.'], 201);
    }

    public function update(Request $request, Deck $deck): JsonResponse
    {
        $data = $this->validated($request);
        if ($data['language'] !== $deck->language && $deck->terms()->exists()) {
            return response()->json(['message' => '단어가 들어 있어 언어는 바꿀 수 없습니다.'], 422);
        }
        $deck->update($data);

        return response()->json(['deck' => $deck, 'message' => '단어장을 저장했습니다.']);
    }

    public function destroy(Deck $deck): JsonResponse
    {
        $deck->delete();

        return response()->json(['message' => '단어장을 지웠습니다(단어는 그대로 남습니다).']);
    }

    public function attach(Request $request, Deck $deck): JsonResponse
    {
        $data = $request->validate(['term_id' => ['required', Rule::exists('terms', 'id')->where('language', $deck->language)]]);
        if (! $deck->terms()->whereKey($data['term_id'])->exists()) {
            $deck->terms()->attach($data['term_id'], ['order' => (int) $deck->terms()->max('deck_term.order') + 1]);
        }

        return response()->json(['message' => '단어를 넣었습니다.']);
    }

    public function detach(Deck $deck, Term $term): JsonResponse
    {
        $deck->terms()->detach($term->id);

        return response()->json(['message' => '단어를 뺐습니다.']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'language' => ['required', Rule::in(array_keys(Term::LANGUAGES))],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(Deck::KINDS))],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ], [], ['name' => '이름']);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
