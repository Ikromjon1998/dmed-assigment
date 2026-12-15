<?php

namespace App\Actions\Auth;

use App\Models\User;
use Laravel\Sanctum\NewAccessToken;

final class IssueAccessToken
{
    /**
     * Label for tokens whose client did not say which device it is.
     */
    public const string DEFAULT_NAME = 'api';

    /**
     * Create a personal access token for the user.
     *
     * The single place that decides how tokens are named and how long they
     * live (config/sanctum.php, "expiration").
     */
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
