<?php

namespace App\Http\Controllers\Api\User;

use App\Actions\User\SaveVocabulary;
use App\Http\Requests\User\ListRequest;
use App\Http\Requests\User\WordRequest;
use App\Http\Resources\User\VocabularyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class VocabularyController extends UserController
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return VocabularyResource::collection($request->account()->vocabulary()->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate($request->integer('per_page', 20)));
    }

    public function show(Request $request, int $vocabulary): VocabularyResource
    {
        $user = $this->account($request);
        $entry = $user->vocabulary()->findOrFail($vocabulary);
        Gate::forUser($user)->authorize('view', $entry);

        return new VocabularyResource($entry);
    }

    public function store(WordRequest $request, SaveVocabulary $save): JsonResponse
    {
        $entry = $save($request->account(), $request->string('word')->toString(), $request->string('language')->toString());

        return (new VocabularyResource($entry))->response()->setStatusCode($entry->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $vocabulary): Response
    {
        $user = $this->account($request);
        $entry = $user->vocabulary()->findOrFail($vocabulary);
        Gate::forUser($user)->authorize('delete', $entry);
        $entry->delete();

        return response()->noContent();
    }
}
