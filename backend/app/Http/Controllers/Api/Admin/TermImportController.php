<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Deck;
use App\Support\TermImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TermImportController extends Controller
{
    public function __invoke(Request $request, TermImporter $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'deck_id' => ['nullable', 'exists:decks,id'],
        ], [], ['file' => 'CSV 파일']);

        $deck = $request->filled('deck_id') ? Deck::find($request->input('deck_id')) : null;

        return response()->json(['result' => $importer->import($request->file('file')->getRealPath(), $deck)]);
    }
}
