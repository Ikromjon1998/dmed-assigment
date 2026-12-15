<?php

namespace App\Http\Requests\Auth;

class LoginRequest extends AuthRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            ...$this->deviceNameRules(),
        ];
    }
}
