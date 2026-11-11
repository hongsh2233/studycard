<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\StudySet;
use App\Support\TermImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TermImportController extends Controller
{
    public function __invoke(Request $request, TermImporter $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'study_set_id' => ['nullable', 'exists:study_sets,id'],
        ], [], ['file' => 'CSV 파일']);

        $set = $request->filled('study_set_id') ? StudySet::find($request->input('study_set_id')) : null;
        $result = $importer->import($request->file('file')->getRealPath(), $set);
        \App\Support\Audit::log('term.imported', $set, null, ['created' => $result['created'], 'updated' => $result['updated'], 'skipped' => $result['skipped']]);

        return response()->json(['result' => $result]);
    }
}
