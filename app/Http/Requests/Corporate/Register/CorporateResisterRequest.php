<?php

namespace App\Http\Requests\Corporate\Register;

use Illuminate\Foundation\Http\FormRequest;

class CorporateResisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => 'required|email:rfc|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z0-9._-]+$/', 'unique:users,username'],
            'fullname' => ['required', 'string', 'min:2', 'max:120', 'not_regex:/https?:\/\//i'],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            // Anti-bot checks: honeypot must stay empty, and form must stay open >= 3 seconds.
            'website' => 'nullable|max:0',
            'form_duration_ms' => 'required|integer|min:3000',
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'Username may only contain letters, numbers, dots, underscores, and hyphens.',
            'fullname.not_regex' => 'Full name cannot contain URLs.',
            'phone.regex' => 'Please enter a valid contact number.',
            'website.max' => 'Invalid submission.',
            'form_duration_ms.required' => 'Please submit the registration form from the signup page.',
            'form_duration_ms.min' => 'Submission was too fast. Please try again.',
        ];
    }
}
