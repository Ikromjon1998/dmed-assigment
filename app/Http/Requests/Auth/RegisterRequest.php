<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends AuthRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'string', Password::min(8), 'max:255'],
            ...$this->deviceNameRules(),
        ];
    }

    /**
     * The attributes of the new user, without the token label.
     *
     * @return array<string, mixed>
     */
    public function userAttributes(): array
    {
        return $this->safe()->only(['name', 'email', 'password']);
    }
}
