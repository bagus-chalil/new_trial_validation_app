<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // Uniqueness is only enforced when `id` is present (a real edit,
        // identified by row — see UserController::store()): that's the only
        // case where the submitted email could collide with a *different*
        // user's row. The legacy create-or-update-by-email flow (no `id`
        // sent) deliberately matches an existing row by email on purpose, so
        // enforcing uniqueness there would reject the exact upsert it's
        // meant to do.
        $emailRules = ['required', 'email', 'max:191'];
        if ($this->filled('id')) {
            $emailRules[] = Rule::unique('users', 'email')->ignore($this->input('id'));
        }

        // A password is only mandatory for a brand new account. When an existing
        // user is edited (by id, or matched by email) it may stay empty, which
        // keeps the current password: that is how a role alone gets changed.
        $isExisting = $this->filled('id') || User::where('email', (string) $this->input('email'))->exists();
        $passwordRules = $isExisting ? ['nullable', 'string', 'min:8'] : ['required', 'string', 'min:8'];

        return [
            'id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => ['required', 'string', 'max:191'],
            'email' => $emailRules,
            'password' => $passwordRules,
            'role' => ['required', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): array
    {
        $data = parent::validated($key, $default);
        $data['role'] = trim($data['role']);

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('admin.attributes.name'),
            'email' => __('admin.attributes.email'),
            'password' => __('admin.attributes.password'),
            'role' => __('admin.attributes.role'),
        ];
    }
}
