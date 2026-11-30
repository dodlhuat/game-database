<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'newsletter_opt_in' => ['boolean'],
            'terms_accepted' => ['required', 'accepted'],
            // Terms § 1: registering and borrowing require the age of 18
            'age_confirmed' => ['required', 'accepted'],
            // Honeypot, checked silently in RegisterController.
            'website' => ['nullable', 'string', 'max:255'],
            'form_loaded_at' => ['required', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $loadedAt = $this->integer('form_loaded_at');
            $elapsed = (int) (microtime(true) * 1000) - $loadedAt;

            if ($elapsed < 3000) {
                $validator->errors()->add('form', 'Bitte versuche es erneut.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Name ist erforderlich.',
            'email.required' => 'E-Mail ist erforderlich.',
            'email.unique' => 'Diese E-Mail-Adresse ist bereits registriert.',
            'password.required' => 'Passwort ist erforderlich.',
            'password.min' => 'Das Passwort muss mindestens 8 Zeichen lang sein.',
            'password.confirmed' => 'Die Passwörter stimmen nicht überein.',
            'terms_accepted.required' => 'Du musst die Nutzungsbedingungen akzeptieren.',
            'terms_accepted.accepted' => 'Du musst die Nutzungsbedingungen akzeptieren.',
            'age_confirmed.required' => 'Die Registrierung ist ab 18 Jahren möglich.',
            'age_confirmed.accepted' => 'Die Registrierung ist ab 18 Jahren möglich.',
        ];
    }
}
