<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    /** @return array<int, mixed> */
    public static function rules(): array
    {
        $password = Password::min(12)->letters()->mixedCase()->numbers()->symbols();

        if (config('security.passwords.check_compromised')) {
            $password->uncompromised(3);
        }

        return ['required', 'string', 'confirmed', 'max:128', 'not_regex:/\s/', $password];
    }
}
