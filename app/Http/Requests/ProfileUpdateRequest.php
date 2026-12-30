<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates and authorises authenticated member profile updates
 * (name, unique email, social handles, Discord ID, and content shield bypass).
 */
class ProfileUpdateRequest extends FormRequest
{
    /**
     * Determine whether the current user is authorised to update their profile.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Normalise incoming profile fields prior to validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('name')) {
            $merged['name'] = trim((string) $this->input('name', ''));
        }

        if ($this->has('email')) {
            $merged['email'] = strtolower(trim((string) $this->input('email', '')));
        }

        foreach (['twitter_handle', 'facebook_handle', 'discord_id'] as $field) {
            if ($this->has($field) && $this->input($field) !== null) {
                $merged[$field] = trim((string) $this->input($field));
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()?->id),
            ],
            'twitter_handle' => ['nullable', 'string', 'max:255'],
            'facebook_handle' => ['nullable', 'string', 'max:255'],
            'discord_id' => ['nullable', 'string', 'max:64'],
            'content_shield_bypass' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Return localised validation messages via the Lexicon Codex.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => lexicon('val_Profile_NameRequired', 'Please enter your display name.'),
            'email.required' => lexicon('val_Profile_EmailRequired', 'Please enter your email address.'),
            'email.email' => lexicon('val_Profile_EmailInvalid', 'Please enter a valid email address.'),
            'email.unique' => lexicon('val_Profile_EmailUnique', 'That email address is already registered to another account.'),
        ];
    }
}
