<?php

namespace App\Actions\MasterData;

use App\Models\MdBrand;
use App\Models\MdCustomer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Create or update a customer with its brands, and add one brand to a customer. The rules live here because
 * two doors use them: the Customer & Brand page and the chatbot's form.
 */
class SaveCustomer
{
    /** "kki ces" means KKI-CES: every stored code uses hyphens, so fix it instead of refusing it. */
    public static function normalizeCode(string $code): string
    {
        return trim((string) preg_replace('/[\s_-]+/u', '-', strtoupper(trim($code))), '-');
    }

    public static function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * @param  array<string, mixed>  $input  id, code, name, customer_code, category, brands (commas or lines)
     *
     * @throws ValidationException
     */
    public function __invoke(array $input): MdCustomer
    {
        $id = filled($input['id'] ?? null) ? (int) $input['id'] : null;
        $data = self::validate($input);

        $names = self::brandNames((string) ($data['brands'] ?? ''));

        return DB::transaction(function () use ($id, $data, $names) {
            $customer = $id === null ? new MdCustomer(['source' => 'manual']) : MdCustomer::query()->findOrFail($id);
            $customer->code = strtoupper(trim($data['code']));
            $customer->name = trim($data['name']);
            $customer->customer_code = trim((string) ($data['customer_code'] ?? '')) ?: null;
            $customer->category = trim((string) ($data['category'] ?? '')) ?: null;
            if ($id === null) {
                $customer->is_active = true;
            }
            $customer->save();

            // The list is the truth: brands left out are switched off (history stays), new ones added.
            foreach ($names as $name) {
                MdBrand::query()->updateOrCreate(['customer_id' => $customer->id, 'name' => $name], ['is_active' => true]);
            }
            MdBrand::query()->where('customer_id', $customer->id)->whereNotIn('name', $names)->update(['is_active' => false]);

            return $customer;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>|null  $only  check just these fields (the chatbot asks one at a time)
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function validate(array $input, ?array $only = null): array
    {
        $id = filled($input['id'] ?? null) ? (int) $input['id'] : null;
        $input['code'] = self::normalizeCode((string) ($input['code'] ?? ''));
        $input['name'] = self::normalizeName((string) ($input['name'] ?? ''));

        $rules = [
            'id' => ['nullable', 'integer'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
            'name' => ['required', 'string', 'max:200', Rule::unique('md_customers', 'name')->ignore($id)],
            'customer_code' => ['nullable', 'string', 'max:20'],
            'category' => ['nullable', 'string', 'max:60'],
            'brands' => ['nullable', 'string', 'max:5000'],
        ];

        return Validator::make($input, $only === null ? $rules : array_intersect_key($rules, array_flip($only)), [
            'code.required' => __('customer_brand.guide.code_required'),
            'code.regex' => __('customer_brand.guide.code_format'),
            'code.max' => __('customer_brand.guide.code_max'),
            'name.required' => __('customer_brand.guide.name_required'),
            'name.unique' => self::nameTakenMessage($input['name']),
        ])->validate();
    }

    /** @return list<string> */
    public static function brandNames(string $list): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $b) => mb_substr(trim($b), 0, 150),
            preg_split('/[\r\n,]+/', $list) ?: [],
        ), fn (string $b) => $b !== '')));
    }

    /**
     * Additive only: one more brand for an existing customer.
     *
     * @throws ValidationException
     */
    public function addBrand(MdCustomer $customer, string $name, User $user): MdBrand
    {
        $name = mb_substr(trim($name), 0, 150);

        // Switching a brand back on is a change to the master, not an addition.
        if (Gate::forUser($user)->denies('manage-master-data')
            && MdBrand::query()->where('customer_id', $customer->id)->where('name', $name)->where('is_active', false)->exists()) {
            throw ValidationException::withMessages(['name' => __('customer_brand.guide.brand_inactive', ['brand' => $name])]);
        }

        return MdBrand::query()->updateOrCreate(['customer_id' => $customer->id, 'name' => $name], ['is_active' => true]);
    }

    /** Say which customer already has this name and what to do, instead of only "already used". */
    private static function nameTakenMessage(string $name): string
    {
        $existing = MdCustomer::query()->where('name', $name)->first();
        if ($existing === null) {
            return '';
        }

        return __($existing->is_active ? 'customer_brand.guide.name_taken' : 'customer_brand.guide.name_taken_inactive', [
            'name' => $existing->name,
            'code' => $existing->code,
        ]);
    }
}
