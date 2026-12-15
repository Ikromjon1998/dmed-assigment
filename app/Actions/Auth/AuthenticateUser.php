<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;

final class AuthenticateUser
{
    /**
     * Find the user for these credentials.
     *
     * A wrong password and an unknown e-mail fail in exactly the same way,
     * so the API never reveals whether an address is registered. The
     * framework turns the exception into a 401 response.
     *
     * @throws AuthenticationException
     */
    public function handle(string $email, string $password): User
    {
        $user = User::firstWhere('email', $email);

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw new AuthenticationException(__('auth.failed'));
        }

        return $user;
    }
}
