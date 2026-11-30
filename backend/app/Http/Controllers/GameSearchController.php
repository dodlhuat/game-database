<?php

namespace App\Http\Controllers;

use App\Http\Resources\GameResource;
use App\Models\Favorite;
use App\Models\Game;
use App\Services\ReservationQueue;
use App\Services\SmartSearch\QueryParser;
use App\Services\SmartSearch\SimilarityScorer;
use App\Support\GameFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameSearchController extends Controller
{
    public function __construct(
        private readonly QueryParser $parser,
        private readonly SimilarityScorer $scorer,
        private readonly ReservationQueue $queue,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();

        if ($q === '') {
            return response()->json(['data' => [], 'meta' => ['intent' => 'EMPTY']]);
        }

        $parsed = $this->parser->parse($q);
        $userId = auth('sanctum')->id();

        $baseQuery = Game::query()
            ->where('is_active', true)
            ->with(['tags', 'mechanics', 'languages'])
            ->withCount('copies')
            ->withCount(['copies as available_copies_count' => function ($q): void {
                $q->whereNotIn('condition', ['LOCKED', 'REVIEW', 'DAMAGED'])
                    ->whereDoesntHave('activeLoans');
            }])
            ->withCount('reviews')
            // The list filters apply to the search too, so they never silently drop out
            ->tap(fn ($q) => GameFilters::apply($q, $request));

        $meta = [];

        switch ($parsed['intent']) {
            case 'SIMILARITY':
                $ref = $this->parser->findGameByTitle($parsed['reference'] ?? '');

                if ($ref === null) {
                    $term = $parsed['reference'] ?? '';
                    $games = $baseQuery
                        ->whereLike('title', "%{$term}%")
                        ->orderBy('title')
                        ->get();
                    $meta = ['intent' => 'FULLTEXT', 'query' => $term];
                } else {
                    $reference = Game::where('is_active', true)
                        ->with(['tags', 'mechanics'])
                        ->findOrFail($ref->id);
                    $all = $baseQuery->get();
                    $games = $this->scorer->score($reference, $all);
                    $meta = [
                        'intent' => 'SIMILARITY',
                        'reference_title' => $reference->title,
                        'reference_slug' => $reference->slug,
                    ];
                }
                break;

            case 'MECHANIC':
                $slug = $parsed['slug'] ?? '';
                $games = $baseQuery
                    ->whereHas('mechanics', fn ($q) => $q->where('slug', $slug))
                    ->orderBy('title')
                    ->get();
                $meta = ['intent' => 'MECHANIC', 'slug' => $slug];
                break;

            case 'TAG':
                $slug = $parsed['slug'] ?? '';
                $games = $baseQuery
                    ->whereHas('tags', fn ($q) => $q->where('slug', $slug))
                    ->orderBy('title')
                    ->get();
                $meta = ['intent' => 'TAG', 'slug' => $slug];
                break;

            default:
                $term = $parsed['query'] ?? $q;
                $games = $baseQuery
                    ->where(function ($query) use ($term): void {
                        $query->whereLike('title', "%{$term}%")
                            ->orWhereLike('description', "%{$term}%");
                    })
                    ->orderBy('title')
                    ->get();
                $meta = ['intent' => 'FULLTEXT'];
                break;
        }

        $this->queue->applyHolds(collect($games), $userId);

        if ($userId) {
            $favoritedIds = Favorite::where('user_id', $userId)->pluck('game_id')->flip();
            $games->each(fn (Game $game) => $game->is_favorited = $favoritedIds->has($game->id));
        }

        return response()->json([
            'data' => GameResource::collection($games),
            'meta' => $meta,
        ]);
    }
}
