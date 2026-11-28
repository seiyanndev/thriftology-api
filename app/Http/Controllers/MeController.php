<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The signed-in user's own profile.
 */
class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        // The guard may have just created the profile, which would otherwise make this GET answer 201.
        return (new ProfileResource($request->user()))->response()->setStatusCode(Response::HTTP_OK);
    }

    public function update(UpdateProfileRequest $request): ProfileResource
    {
        $profile = $request->user();
        $profile->update($request->validated());

        return new ProfileResource($profile);
    }
}
