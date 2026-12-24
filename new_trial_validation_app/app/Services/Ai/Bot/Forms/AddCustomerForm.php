<?php

namespace App\Services\Ai\Bot\Forms;

use App\Actions\MasterData\SaveCustomer;
use App\Models\MdCustomer;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** New customer (code, name, brands): the same as "Tambah Customer" on the Customer & Brand page. */
class AddCustomerForm extends ChatForm
{
    public function __construct(private readonly SaveCustomer $save) {}

    public function key(): string
    {
        return 'add_customer';
    }

    public function deny(User $user): ?string
    {
        if (Gate::forUser($user)->allows('add-customers')) {
            return null;
        }

        return __('bot_form.forms.add_customer.denied');
    }

    public function guides(): array
    {
        return ['add_customer'];
    }

    public function subject(): string
    {
        return '(?:customer|customers|pelanggan|klien|client|cust|costumer|custumer|kustomer|고객사?)';
    }

    public function fields(User $user): array
    {
        return ['code' => true, 'name' => true, 'brands' => false];
    }

    public function describe(): array
    {
        return [
            'code' => 'Kode singkat perusahaan customer, misalnya AIT atau KKI-CES',
            'name' => 'Nama lengkap perusahaan customer, misalnya PT Avo Innovation Technology',
            'brands' => 'Nama brand (merek) milik customer; boleh lebih dari satu',
        ];
    }

    public function labels(): array
    {
        return [
            'code' => 'kode(?:nya)?|code|코드',
            'name' => 'nama(?:nya)?|name|이름|회사명',
            'brands' => 'brand(?:nya|s)?|merek(?:nya)?|merk(?:nya)?|브랜드',
        ];
    }

    public function accept(User $user, string $field, string $answer, array $values): mixed
    {
        if ($field === 'brands') {
            return implode("\n", SaveCustomer::brandNames(preg_replace('/\s+dan\s+/iu', ',', $answer) ?? $answer));
        }

        $value = $field === 'code' ? SaveCustomer::normalizeCode($answer) : SaveCustomer::normalizeName($answer);
        SaveCustomer::validate([$field => $value], [$field]);

        return $value;
    }

    public function show(string $field, mixed $value): string
    {
        return str_replace("\n", ', ', (string) $value);
    }

    /** Two companies may share a code (that is allowed), but it is worth a second look. */
    public function warning(array $values): ?string
    {
        $same = MdCustomer::query()->where('code', (string) ($values['code'] ?? ''))->orderBy('name')->limit(3)->pluck('name')->all();

        if ($same === []) {
            return null;
        }

        return __('bot_form.forms.add_customer.same_code', ['code' => $values['code'], 'names' => implode(', ', $same)]);
    }

    public function save(User $user, array $values): array
    {
        $customer = ($this->save)($values);

        return [
            'text' => __('bot_form.forms.add_customer.done', ['name' => $customer->name, 'code' => $customer->code]),
            'href' => route('master-data.customers.index', ['q' => $customer->name], false),
            'link' => __('bot_form.forms.add_customer.link'),
        ];
    }
}
