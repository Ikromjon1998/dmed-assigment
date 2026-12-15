<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request on a route behind "auth:sanctum".
 *
 * Such a request always has a user, so `user()` says exactly that: it
 * returns a User, never null. Controllers can use the familiar
 * `$request->user()` without null checks.
 */
class AuthenticatedRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @throws AuthenticationException
     */
    public function user($guard = null): User
    {
        $user = parent::user($guard);

        return $user instanceof User ? $user : throw new AuthenticationException;
    }
}
