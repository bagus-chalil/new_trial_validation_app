<?php

namespace App\Http\Requests\Projects;

use App\Models\VendorContact;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class SaveVendorContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-finance');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'string', 'max:190'],
            'address' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Vendor names are matched case-insensitively when a PO looks up its
     * contact, so two contacts may not differ only in letter case.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $name = trim((string) $this->input('name'));
            if ($name === '') {
                return;
            }

            $current = $this->route('vendor');
            $ignoreId = $current instanceof VendorContact ? $current->id : null;
            $taken = VendorContact::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if ($taken) {
                $v->errors()->add('name', __('projects.vendors.name_taken'));
            }
        });
    }

    /**
     * @return array{name: string, contact: string, phone: string, email: string, address: string}
     */
    public function payload(): array
    {
        return [
            'name' => trim((string) $this->input('name')),
            'contact' => trim((string) $this->input('contact', '')),
            'phone' => trim((string) $this->input('phone', '')),
            'email' => trim((string) $this->input('email', '')),
            'address' => trim((string) $this->input('address', '')),
        ];
    }
}
