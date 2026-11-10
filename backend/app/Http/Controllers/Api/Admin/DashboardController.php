<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Deck;
use App\Models\Example;
use App\Models\Term;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'term_counts' => Term::selectRaw('language, count(*) as total')->groupBy('language')->pluck('total', 'language'),
            'draft_examples' => Example::where('review_status', 'draft')->count(),
            'decks' => Deck::count(),
            'members' => User::where('role', 'member')->count(),
        ]);
    }
}
