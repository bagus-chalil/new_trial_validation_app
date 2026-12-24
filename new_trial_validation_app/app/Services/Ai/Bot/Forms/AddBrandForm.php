<?php

namespace App\Services\Ai\Bot\Forms;

use App\Actions\MasterData\SaveCustomer;
use App\Models\MdBrand;
use App\Models\MdCustomer;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** One more brand for a customer that is already registered. */
class AddBrandForm extends ChatForm
{
    public function __construct(private readonly SaveCustomer $save) {}

    public function key(): string
    {
        return 'add_brand';
    }

    public function deny(User $user): ?string
    {
        if (Gate::forUser($user)->allows('add-customers')) {
            return null;
        }

        return __('bot_form.forms.add_brand.denied');
    }

    public function guides(): array
    {
        return ['add_brand'];
    }

    public function subject(): string
    {
        return '(?:brand|brands|merek|merk|브랜드)';
    }

    public function fields(User $user): array
    {
        return ['customer' => true, 'brand' => true];
    }

    public function describe(): array
    {
        return [
            'customer' => 'Nama atau kode perusahaan customer pemilik brand',
            'brand' => 'Nama brand (merek) baru yang ditambahkan',
        ];
    }

    public function labels(): array
    {
        return [
            'customer' => 'customer(?:nya)?|pelanggan(?:nya)?|client|klien|고객사?',
            'brand' => 'brand(?:nya)?|merek(?:nya)?|merk(?:nya)?|nama(?:nya)?|브랜드',
        ];
    }

    public function options(User $user, string $field, array $values, string $search = ''): array
    {
        if ($field !== 'customer' || trim($search) === '') {
            return [];
        }
        $like = '%'.addcslashes(trim($search), '%_\\').'%';

        return array_values(MdCustomer::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('id', ctype_digit($search) ? (int) $search : 0)->orWhere('name', 'like', $like)->orWhere('code', 'like', $like))
            ->orderBy('name')->limit(8)->get()
            ->map(fn (MdCustomer $c) => ['value' => (string) $c->id, 'label' => $c->name.' ('.$c->code.')'])
            ->all());
    }

    public function accept(User $user, string $field, string $answer, array $values): mixed
    {
        if ($field === 'customer') {
            $id = $this->choose($field, $answer, $this->options($user, $field, $values, $answer));

            return (int) $id;
        }

        $brand = mb_substr(SaveCustomer::normalizeName($answer), 0, 150);
        if ($brand === '') {
            $this->fail($field, __('bot_form.required'));
        }
        if (isset($values['customer']) && MdBrand::query()->where('customer_id', $values['customer'])->where('name', $brand)->where('is_active', true)->exists()) {
            $this->fail($field, __('bot_form.forms.add_brand.exists', ['brand' => $brand]));
        }

        return $brand;
    }

    public function show(string $field, mixed $value): string
    {
        if ($field !== 'customer') {
            return (string) $value;
        }
        $customer = MdCustomer::query()->whereKey($value)->first();

        return $customer === null ? '-' : $customer->name.' ('.$customer->code.')';
    }

    public function save(User $user, array $values): array
    {
        $customer = MdCustomer::query()->where('is_active', true)->whereKey($values['customer'])->firstOrFail();
        $brand = $this->save->addBrand($customer, (string) $values['brand'], $user);

        return [
            'text' => __('bot_form.forms.add_brand.done', ['brand' => $brand->name, 'name' => $customer->name]),
            'href' => route('master-data.customers.index', ['q' => $customer->name], false),
            'link' => __('bot_form.forms.add_brand.link'),
        ];
    }
}
