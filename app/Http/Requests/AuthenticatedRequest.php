<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * For routes behind "auth:sanctum": `user()` returns a User, never null, so
 * controllers need no null checks.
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
