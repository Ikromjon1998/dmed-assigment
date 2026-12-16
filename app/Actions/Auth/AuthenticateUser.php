<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;

final class AuthenticateUser
{
    /**
     * A wrong password and an unknown e-mail fail with the same answer after
     * the same time, so a failed login does not reveal whether an address is
     * registered. Failures are padded to `auth.timebox_duration` (shared with
     * Laravel's session guard), which must stay above one password check.
     *
     * @throws AuthenticationException
     */
    public function handle(string $email, string $password): User
    {
        $user = (new Timebox)->call(function (Timebox $timebox) use ($email, $password): ?User {
            $user = User::firstWhere('email', $email);

            if ($user === null || ! Hash::check($password, $user->password)) {
                return null;
            }

            $timebox->returnEarly();

            return $user;
        }, config()->integer('auth.timebox_duration', 200_000));

        return $user ?? throw new AuthenticationException(__('auth.failed'));
    }
}
