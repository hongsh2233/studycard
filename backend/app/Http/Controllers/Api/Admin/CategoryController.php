<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** 콘텐츠관리 · 카테고리(4.2) — Category { name, parentId?, sortOrder } */
class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Category::withCount('words')->with('parent:id,name')->orderBy('sort_order')->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $category = Category::create($this->validated($request));
        Audit::log('category.created', $category, null, $category->only(['name', 'parent_id']));

        return response()->json(['category' => $category, 'message' => '카테고리를 만들었습니다.'], 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $data = $this->validated($request, $category);
        if ((int) ($data['parent_id'] ?? 0) === $category->id) {
            return response()->json(['message' => '자기 자신을 상위로 고를 수 없습니다.'], 422);
        }
        $before = $category->only(['name', 'parent_id', 'sort_order']);
        $category->update($data);
        Audit::log('category.updated', $category, $before, $category->only(['name', 'parent_id', 'sort_order']));

        return response()->json(['category' => $category, 'message' => '저장했습니다.']);
    }

    public function destroy(Category $category): JsonResponse
    {
        if ($n = $category->words()->count()) {
            return response()->json(['message' => "이 카테고리를 쓰는 단어가 {$n}개 있어 지울 수 없습니다. 단어의 카테고리를 먼저 바꾸세요."], 422);
        }
        Audit::log('category.deleted', $category, $category->only(['name']));
        $category->delete();

        return response()->json(['message' => '카테고리를 지웠습니다.']);
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('categories')->ignore($category?->id)],
            'parent_id' => ['nullable', 'exists:categories,id'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ], [], ['name' => '카테고리명']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
