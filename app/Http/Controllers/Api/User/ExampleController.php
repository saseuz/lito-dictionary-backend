<?php

namespace App\Http\Controllers\Api\User;

use App\Actions\User\ManageExamples;
use App\Http\Requests\User\ExampleRequest;
use App\Http\Requests\User\ListRequest;
use App\Http\Resources\User\ExampleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ExampleController extends UserController
{
    public function index(ListRequest $request, int $vocabulary): AnonymousResourceCollection
    {
        $parent = $request->account()->vocabulary()->findOrFail($vocabulary);
        Gate::forUser($request->account())->authorize('view', $parent);

        return ExampleResource::collection($parent->examples()->orderBy('id')->cursorPaginate($request->integer('per_page', 20)));
    }

    public function store(ExampleRequest $request, int $vocabulary, ManageExamples $examples): JsonResponse
    {
        return (new ExampleResource($examples->save($request->account(), $vocabulary, null, $request->string('text')->toString())))->response()->setStatusCode(201);
    }

    public function update(ExampleRequest $request, int $vocabulary, int $example, ManageExamples $examples): ExampleResource
    {
        return new ExampleResource($examples->save($request->account(), $vocabulary, $example, $request->string('text')->toString()));
    }

    public function destroy(Request $request, int $vocabulary, int $example): Response
    {
        $user = $this->account($request);
        $entry = $user->vocabulary()->findOrFail($vocabulary)->examples()->findOrFail($example);
        Gate::forUser($user)->authorize('delete', $entry);
        $entry->delete();

        return response()->noContent();
    }
}
