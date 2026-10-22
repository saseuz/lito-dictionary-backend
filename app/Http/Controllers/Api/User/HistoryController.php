<?php

namespace App\Http\Controllers\Api\User;

use App\Actions\User\RecordSearch;
use App\Http\Requests\User\ListRequest;
use App\Http\Requests\User\WordRequest;
use App\Http\Resources\User\HistoryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class HistoryController extends UserController
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return HistoryResource::collection($request->account()->searchHistory()->unexpired()->orderByDesc('searched_at')->orderByDesc('id')->cursorPaginate($request->integer('per_page', 20)));
    }

    public function store(WordRequest $request, RecordSearch $record): JsonResponse
    {
        $entry = $record($request->account(), $request->string('word')->toString(), $request->string('language')->toString(), $request->string('client_event_id')->toString());

        return (new HistoryResource($entry))->response()->setStatusCode($entry->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $history): Response
    {
        $user = $this->account($request);
        $entry = $user->searchHistory()->unexpired()->findOrFail($history);
        Gate::forUser($user)->authorize('delete', $entry);
        $entry->delete();

        return response()->noContent();
    }

    public function clear(Request $request): Response
    {
        $this->account($request)->searchHistory()->delete();

        return response()->noContent();
    }
}
