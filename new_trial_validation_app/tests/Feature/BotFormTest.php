<?php

use App\Models\Improvement;
use App\Models\MdBrand;
use App\Models\MdCustomer;
use App\Models\Trial;
use App\Models\TrialWeighing;
use App\Models\User;
use App\Services\Ai\Bot\Forms\SubmitImprovementForm;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

function botForm(string $action, array $data = []): TestResponse
{
    return test()->postJson(route('bot.form'), ['action' => $action, ...$data])->assertOk();
}

/** Answers one after the other; returns the last step. */
function botFormTalk(string $form, array $answers): TestResponse
{
    $step = botForm('start', ['form' => $form]);
    $token = $step->json('token');
    foreach ($answers as $answer) {
        $step = botForm('answer', ['token' => $token, 'value' => $answer]);
    }

    return $step;
}

function weighingTrial(string $email, string $status = 'Draft'): Trial
{
    return Trial::create([
        'trial_code' => 'TRIAL-20261224-080000-BF01', 'product_name' => 'Chat Serum', 'product_type' => 'Tube',
        'progress_status' => $status, 'current_step' => 'WeighingFilling', 'revision_no' => 0, 'created_by' => $email,
    ]);
}

beforeEach(function () {
    config(['ai.insights.enabled' => false, 'ai.insights.base_url' => 'http://vision.test']);
    Http::preventStrayRequests();
    Cache::flush();
});

test('a customer is asked field by field and saved only after confirming', function () {
    $this->actingAs(User::factory()->create(['role' => 'Admin']));

    $confirm = botFormTalk('add_customer', ['kodenya kki-mju', 'PT  Maju Jaya', 'Glowup dan Senja'])->assertJsonPath('step', 'confirm');
    expect(array_column($confirm->json('rows'), 'value'))->toBe(['KKI-MJU', 'PT Maju Jaya', 'Glowup, Senja']);
    expect(MdCustomer::count())->toBe(0);

    $token = $confirm->json('token');
    botForm('save', ['token' => $token])->assertJsonPath('step', 'done');
    // A second click must not make a second customer.
    botForm('save', ['token' => $token])->assertJsonPath('step', 'done');

    expect(MdCustomer::sole())->code->toBe('KKI-MJU')->name->toBe('PT Maju Jaya');
    expect(MdBrand::pluck('name')->all())->toEqualCanonicalizing(['Glowup', 'Senja']);
});

test('wrong values are explained and asked again; optional ones can be skipped', function () {
    $this->actingAs(User::factory()->create(['role' => 'Admin']));
    MdCustomer::create(['code' => 'OLD', 'name' => 'PT Lama', 'is_active' => true]);

    $step = botFormTalk('add_customer', ['KKI MJU!!'])->assertJsonPath('field', 'code');
    expect($step->json('error'))->not->toBeNull();

    $step = botFormTalk('add_customer', ['OLD', 'PT Lama'])->assertJsonPath('field', 'name');
    expect($step->json('error'))->toContain('PT Lama');

    botFormTalk('add_customer', ['NEW', 'PT Baru', 'simpan'])->assertJsonPath('step', 'confirm')->assertJsonPath('rows.2.value', '-');
});

test('a value can be changed from the summary', function () {
    $this->actingAs(User::factory()->create(['role' => 'Admin']));
    $token = botFormTalk('add_customer', ['AAA', 'PT Satu', 'lewati'])->json('token');

    botForm('edit', ['token' => $token, 'field' => 'code'])->assertJsonPath('step', 'ask')->assertJsonPath('field', 'code');
    botForm('answer', ['token' => $token, 'value' => 'BBB'])->assertJsonPath('step', 'confirm')->assertJsonPath('rows.0.value', 'BBB');
});

test('a question in between keeps the form where it was; cancel saves nothing', function () {
    $this->actingAs(User::factory()->create(['role' => 'Admin']));
    $token = botFormTalk('add_customer', ['AAA'])->json('token');

    botForm('answer', ['token' => $token, 'value' => 'kode itu apa sih?'])->assertJsonPath('step', 'question')->assertJsonPath('field', 'name');
    botForm('answer', ['token' => $token, 'value' => 'batal'])->assertJsonPath('step', 'cancelled');
    botForm('save', ['token' => $token])->assertJsonPath('step', 'expired');
    expect(MdCustomer::count())->toBe(0);
});

test('access is checked at the start and again when saving, and a token works only for its owner', function () {
    $admin = User::factory()->create(['role' => 'Admin']);
    $staff = User::factory()->create(['role' => 'Staff', 'department' => 'PROD']);

    $this->actingAs($staff);
    botForm('start', ['form' => 'add_customer'])->assertJsonPath('step', 'denied');

    $this->actingAs($admin);
    $token = botFormTalk('add_customer', ['AAA', 'PT Satu', 'lewati'])->json('token');

    $this->actingAs($staff);
    botForm('save', ['token' => $token])->assertJsonPath('step', 'expired');

    $admin->role = 'Staff';
    $admin->department = 'PROD';
    $admin->save();
    $this->actingAs($admin->fresh());
    botForm('save', ['token' => $token])->assertJsonPath('step', 'denied');
    expect(MdCustomer::count())->toBe(0);
});

test('a sentence starts the form with the values the AI copied from it, each one validated', function () {
    config(['ai.insights.enabled' => true]);
    Http::fake(['*/api/insights/fill' => Http::response(['status' => 'OK', 'values' => ['code' => 'SAK!', 'name' => 'PT Sinar Abadi', 'role' => 'Admin']])]);
    $this->actingAs(User::factory()->create(['role' => 'Admin']));

    $response = $this->postJson(route('bot.ask'), ['question' => 'tolong tambahin customer PT Sinar Abadi kodenya SAK!'])
        ->assertOk()->assertJsonPath('intent', 'start_form')->assertJsonPath('form.field', 'code');

    expect($response->json('form.rows'))->toHaveCount(1)->and($response->json('form.rows.0.value'))->toBe('PT Sinar Abadi');
    expect($response->json('form.error'))->not->toBeNull();
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/fill') && array_column($r['fields'], 'name') === ['code', 'name', 'brands']);
});

test('a brand is added to a customer picked from several matches', function () {
    $this->actingAs(User::factory()->create(['role' => 'Admin']));
    $first = MdCustomer::create(['code' => 'ZN1', 'name' => 'PT Zen Satu', 'is_active' => true]);
    MdCustomer::create(['code' => 'ZN2', 'name' => 'PT Zen Dua', 'is_active' => true]);

    $step = botFormTalk('add_brand', ['zen'])->assertJsonPath('field', 'customer');
    expect($step->json('options'))->toHaveCount(2);

    $token = $step->json('token');
    botForm('answer', ['token' => $token, 'value' => (string) $first->id])->assertJsonPath('field', 'brand');
    botForm('answer', ['token' => $token, 'value' => 'Kirana'])->assertJsonPath('step', 'confirm');
    botForm('save', ['token' => $token])->assertJsonPath('step', 'done');

    expect(MdBrand::sole())->name->toBe('Kirana')->customer_id->toBe($first->id);
});

test('weights pasted from Excel are saved to one\'s own trial', function () {
    $staff = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    $trial = weighingTrial('owner@local.test');
    $this->actingAs($staff);

    $step = botFormTalk('fill_weighing', [])->assertJsonPath('field', 'trial');
    $token = $step->json('token');
    botForm('answer', ['token' => $token, 'value' => (string) $step->json('options.0.value')])->assertJsonPath('field', 'section');
    botForm('answer', ['token' => $token, 'value' => 'filling'])->assertJsonPath('field', 'samples');
    $bad = botForm('answer', ['token' => $token, 'value' => "30,12\n30.15 abc"])->assertJsonPath('field', 'samples');
    expect($bad->json('error'))->toContain('abc');
    botForm('answer', ['token' => $token, 'value' => "30,12\r\n30.15\r\n30,20"])->assertJsonPath('step', 'confirm');
    expect(TrialWeighing::count())->toBe(0);
    botForm('save', ['token' => $token])->assertJsonPath('step', 'done');

    expect(TrialWeighing::where('trial_id', $trial->id)->where('section', 'Filling')->orderBy('item_no')->pluck('weight_value')->map(fn ($v) => (float) $v)->all())
        ->toBe([30.12, 30.15, 30.2]);
});

test('weights cannot go to a trial that is under review or belongs to somebody else', function () {
    weighingTrial('someone@local.test', 'Ready for Approval');
    $this->actingAs(User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']));

    $step = botForm('start', ['form' => 'fill_weighing']);
    if ($step->json('step') === 'ask') {
        $step = botForm('answer', ['token' => $step->json('token'), 'value' => 'TRIAL-20261224-080000-BF01'])->assertJsonPath('field', 'trial');
        expect($step->json('error'))->not->toBeNull();
    } else {
        $step->assertJsonPath('step', 'denied');
    }
});

test('an improvement idea is prepared for the form, where the photo is added, also by a Viewer', function () {
    Storage::fake('project_files');
    $this->actingAs($staff = User::factory()->create(['role' => 'Staff', 'department' => 'PROD']));
    $step = botFormTalk('submit_improvement', ['Tutup botol miring', 'Sering terjadi di line 3 shift malam', 'Tutup dipasang manual', 'lewati']);
    $token = $step->json('token');
    while ($step->json('step') === 'ask') {
        $step = $step->json('optional')
            ? botForm('skip', ['token' => $token])
            : botForm('answer', ['token' => $token, 'value' => (string) $step->json('options.0.value')]);
    }
    $step->assertJsonPath('step', 'confirm');
    // Chat takes no files, so nothing is submitted yet: the link opens the form with the answers in it.
    $href = botForm('save', ['token' => $token])->assertJsonPath('step', 'done')->json('href');
    expect(Improvement::count())->toBe(0);
    $draft = null;
    $this->get($href)->assertInertia(function ($page) use (&$draft) {
        $page->where('openCreate', true)->where('draft.title', 'Tutup botol miring')->where('draft.background', 'Tutup dipasang manual');
        $draft = $page->toArray()['props']['draft'];
    });

    $this->post(route('projects.improvements.store'), $draft + ['files' => [UploadedFile::fake()->image('miring.jpg')]])->assertSessionHasNoErrors();
    expect(Improvement::sole()->title)->toBe('Tutup botol miring')
        ->and(SubmitImprovementForm::draft($staff))->toBeNull();

    $this->actingAs(User::factory()->create(['role' => 'Viewer']));
    botForm('start', ['form' => 'submit_improvement'])->assertJsonPath('step', 'ask');
});

test('guests and unknown forms are refused, and the switch turns it off', function () {
    $this->postJson(route('bot.form'), ['action' => 'start', 'form' => 'add_customer'])->assertUnauthorized();

    $this->actingAs(User::factory()->create(['role' => 'Admin']));
    $this->postJson(route('bot.form'), ['action' => 'start', 'form' => 'delete_everything'])->assertUnprocessable();

    config(['ai.bot_form.enabled' => false]);
    $this->postJson(route('bot.form'), ['action' => 'start', 'form' => 'add_customer'])->assertNotFound();
});
