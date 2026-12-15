<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What registration and login have in common.
 */
abstract class AuthRequest extends FormRequest
{
    /**
     * Optional label for the issued token, e.g. "Ikrom's iPhone".
     */
    public function deviceName(): ?string
    {
        $name = $this->validated('device_name');

        return is_string($name) ? $name : null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function deviceNameRules(): array
    {
        return ['device_name' => ['sometimes', 'string', 'max:255']];
    }

    /**
     * E-mail addresses are compared case-insensitively.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
