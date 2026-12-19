<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\IdentityUi\Http;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use LogicException;

final class LoginRequest extends FormRequest
{
    public static function field(): string
    {
        $field = config('identity-ui.login_field');
        if (! is_string($field) || ! preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $field)
            || str_contains(strtolower($field), 'password') || in_array(strtolower($field), ['remember', 'token'], true)) {
            throw new LogicException('identity-ui::auth.invalid_login_field');
        }

        return $field;
    }

    public function rules(): array
    {
        $field = self::field();
        $identifier = ['required', 'string', 'max:255'];
        if ($field === 'email') {
            $identifier[] = 'email';
        }
        $rules = [$field => $identifier, 'password' => ['required', 'string', 'max:4096']];
        if (config('identity-ui.remember_me') === true) {
            $rules['remember'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [self::field() => __(config('identity-ui.login_label')), 'password' => __('identity-ui::auth.password')];
    }

    public function safeOldInput(): array
    {
        $field = self::field();
        $identifier = $this->input($field);

        return is_string($identifier) && mb_strlen($identifier) <= 255 ? [$field => $identifier] : [];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(redirect()->route('login')->withErrors($validator)->withInput($this->safeOldInput()));
    }
}
