<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;

        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:50', Rule::unique('users', 'username')->ignore($userId)],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($userId)],
            'role' => ['required', Rule::in(User::ROLES)],
            'password' => ['nullable', 'string', 'min:8'],
            'is_active' => ['boolean'],
        ];
    }

    /** Plain-language messages, shown next to the field they belong to. */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the person\'s full name.',
            'username.required' => 'Enter a username — this is what they type to sign in.',
            'username.unique' => 'The username ":input" is already used by another account. Choose a different one.',
            'username.max' => 'The username can be at most 50 characters.',
            'email.required' => 'Enter an email address — password-reset links are sent there.',
            'email.email' => '":input" is not a valid email address (example: name@gmail.com).',
            'email.unique' => 'The email ":input" is already used by another account. Each account needs its own email.',
            'role.required' => 'Choose the account type.',
            'role.in' => 'Choose a valid account type.',
            'password.required' => 'Enter a password for the new account.',
            'password.min' => 'The password must be at least 8 characters long.',
        ];
    }
}
