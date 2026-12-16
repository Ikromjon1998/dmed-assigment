<?php

namespace App\Actions\Auth;

use App\Models\User;
use Laravel\Sanctum\NewAccessToken;

final class IssueAccessToken
{
    public const string DEFAULT_NAME = 'api';

    public function handle(User $user, ?string $deviceName = null): NewAccessToken
    {
        $minutes = config()->integer('sanctum.expiration');

        $token = $user->createToken(
            name: $deviceName ?? self::DEFAULT_NAME,
            expiresAt: $minutes > 0 ? now()->addMinutes($minutes) : null,
        );

        // The owner is already known; this saves a query when it is serialized.
        $token->accessToken->setRelation('tokenable', $user);

        return $token;
    }
}
