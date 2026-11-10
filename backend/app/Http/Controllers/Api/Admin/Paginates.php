<?php

namespace App\Http\Controllers\Api\Admin;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** 교회 관리자 API와 같은 목록 응답 모양: { data, meta: { current_page, last_page, total, per_page } } */
trait Paginates
{
    protected function paginated(LengthAwarePaginator $page, ?callable $map = null): array
    {
        $items = collect($page->items());

        return [
            'data' => $map ? $items->map($map)->values() : $items->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
        ];
    }
}
