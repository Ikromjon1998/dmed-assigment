<?php

namespace App\Http\Controllers\Api;

use App\Actions\Auth\AuthenticateUser;
use App\Actions\Auth\IssueAccessToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\AuthenticatedRequest;
use App\Http\Resources\AccessTokenResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, IssueAccessToken $issueAccessToken): JsonResponse
    {
        $user = User::create($request->userAttributes());

        return AccessTokenResource::make($issueAccessToken->handle($user, $request->deviceName()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function login(
        LoginRequest $request,
        AuthenticateUser $authenticateUser,
        IssueAccessToken $issueAccessToken,
    ): AccessTokenResource {
        $user = $authenticateUser->handle(
            $request->string('email')->value(),
            $request->string('password')->value(),
        );

        return AccessTokenResource::make($issueAccessToken->handle($user, $request->deviceName()));
    }

    public function logout(AuthenticatedRequest $request): Response
    {
        // Revokes only the token used for this request.
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
