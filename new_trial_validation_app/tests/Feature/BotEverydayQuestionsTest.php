<?php

use App\Models\MasterOption;
use App\Models\Trial;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/*
 * The questions people really type, in the way they type them. Everything here must work with the AI switched
 * off: the rules and the manual answer at once, the AI only helps with what is left. Add a line for every
 * question the bot missed; " >> " separates the turns of one chat.
 */

test('everyday questions about trials and work are understood without AI', function (string $expected, string $question) {
    foreach (['Tube', 'Mixing'] as $type) {
        MasterOption::create(['type' => 'product_type', 'name' => $type, 'is_active' => 1, 'sort_order' => 1]);
    }
    $user = User::factory()->create(['role' => 'Super Admin', 'email' => 'owner@local.test']);
    Trial::create([
        'trial_code' => 'TRIAL-20260101-000001-ZZZ1', 'product_name' => 'Sunscreen', 'product_type' => 'Tube', 'progress_status' => 'In Review',
        'current_step' => 'Review', 'revision_no' => 0, 'created_by' => 'owner@local.test',
    ]);

    $intent = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => $question])->assertOk()->json('intent');

    expect($intent)->toBeIn(explode(',', $expected));
})->with([
    ['my_queue', 'apa kerjaan saya'],
    ['my_queue', 'kerjaan gue apa aja'],
    ['my_queue', 'kerjaan ku hari ini apa'],
    ['my_queue', 'ada tugas apa buat saya'],
    ['my_queue', 'saya harus ngapain'],
    ['my_queue', 'saya harus ngapain sekarang'],
    ['my_queue', 'apa yg hrs saya kerjakan'],
    ['my_queue', 'ada yang nunggu saya ga'],
    ['my_queue', 'apa yang menunggu saya'],
    ['my_queue', 'to do list saya'],
    ['my_queue', 'apa aja yang pending di saya'],
    ['my_queue', 'tugas sy hari ini'],
    ['my_queue', 'ada yang perlu saya review?'],
    ['my_queue', 'review yang menunggu saya'],
    ['my_queue', 'apa yang harus saya approve'],
    ['my_queue', 'approval yang nunggu saya'],
    ['my_queue', 'trial yang harus saya review'],
    ['my_trials', 'trial saya yang perlu direvisi'],
    ['my_queue,my_trials', 'draft saya'],
    ['my_queue,my_trials', 'draft saya ada berapa'],
    ['my_trials', 'trial saya'],
    ['my_trials', 'trial yang saya buat'],
    ['my_trials', 'trial gue yang masih draft'],
    ['my_trials', 'trial saya yang ditolak'],
    ['trials_by_status', 'trial yang butuh persetujuan'],
    ['trials_by_status', 'trial yang belum diapprove'],
    ['trials_by_status', 'trial yg blm di approve ada brp'],
    ['trials_by_status', 'trial yang nunggu approval'],
    ['trials_by_status', 'trial yang sudah diapprove'],
    ['trials_by_status', 'trial yang sudah selesai'],
    ['trials_by_status', 'trial yang lagi direview'],
    ['trials_by_status', 'trial yang belum direview'],
    ['trials_by_status', 'trial yang gagal'],
    ['trials_by_status', 'trial yang ditolak apa aja'],
    ['trials_by_status', 'trial apa aja yang masih draft'],
    ['trials_by_status', 'ada berapa trial'],
    ['trials_by_status', 'trial Tube ada berapa'],
    ['trials_by_status', 'yang perlu revisi apa aja'],
    ['summary', 'trial yang masih jalan'],
    ['stuck_trials', 'trial yang lama ga gerak'],
    ['stuck_trials', 'trial yang nyangkut'],
    ['stuck_trials', 'trial mana yang telat'],
    ['stuck_trials', 'trial yang lama banget belum selesai'],
    ['latest_trials', 'trial terakhir apa'],
    ['latest_trials', 'trial paling baru'],
    ['latest_trials', '5 trial terbaru'],
    ['summary', 'rekap trial dong'],
    ['summary', 'kondisi trial sekarang gimana'],
    ['trial_status', 'TRIAL-20260101-000001-ZZZ1 sampai mana'],
    ['trial_reviews', 'TRIAL-20260101-000001-ZZZ1 nunggu siapa'],
    ['trial_reviews', 'siapa yang blm review TRIAL-20260101-000001-ZZZ1'],
    ['trial_not_ok', 'kenapa TRIAL-20260101-000001-ZZZ1 not ok'],
    ['not_ok_hotspots', 'parameter yang sering ng'],
    ['not_ok_hotspots', 'apa yang paling sering not ok'],
    ['step_duration', 'review biasanya berapa hari'],
    ['step_duration', 'approval biasanya berapa lama'],
    ['search_trials', 'cariin trial sunscreen'],
    ['table_search,search_trials', 'ada trial sunscreen ga'],
    ['help', 'bisa bantu apa aja'],
    ['help', 'kamu bisa ngapain aja'],
    ['help', 'apa yang bisa kamu lakukan'],
    ['help', 'fitur kamu apa aja'],
    ['smalltalk', 'hay'],
    ['smalltalk', 'halo kak'],
    ['smalltalk', 'makasih ya'],
    ['smalltalk', 'sipp'],
    ['smalltalk', 'oke makasih'],
    ['im_not_effective', 'im yang belum terbit'],
    ['quality_overview', 'kondisi mutu gimana'],
    ['process_watch', 'proses yang lebih lama dari biasanya'],
    ['trials_by_status', 'saya mau lihat trial yang draft'],
    ['trials_by_status', 'kasih tau saya trial yang ditolak'],
    ['trials_by_status', 'berapa trial yang sudah disetujui'],
]);

test('everyday questions about using the app find their guide, also as a follow-up', function (string $expected, string $chat) {
    $user = User::factory()->create(['role' => 'Super Admin']);
    $context = [];
    $reply = [];
    foreach (explode(' >> ', $chat) as $question) {
        Cache::flush();
        $reply = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => $question, 'context' => $context])->assertOk()->json();
        $context = $reply['context'];
    }

    expect($reply['intent'])->toBe('how_to')->and($context['guide'])->toBeIn(explode(',', $expected));
})->with([
    ['tooling_flow', 'flow check tooling'],
    ['tooling_flow', 'flow check tooling gimana'],
    ['tooling_flow', 'flow check tooling dia gmn'],
    ['tooling_flow', 'gimana flow nya check tooling'],
    ['tooling_flow', 'proses check tooling'],
    ['tooling_flow', 'proses check tooling gimana'],
    ['tooling_flow', 'alur cek tooling dong'],
    ['tooling_flow', 'jelasin check tooling'],
    ['tooling_flow', 'check tooling itu apa'],
    ['tooling_flow', 'tahap check tooling apa aja'],
    ['tooling_flow', 'urutan check tooling'],
    ['tooling_flow', 'workflow tooling'],
    ['tooling_flow', 'check tooling dari awal sampai akhir'],
    ['tooling_flow', 'check tooling habis PRNI ke siapa'],
    ['tooling_to_journey', 'check tooling gak bisa dikonekin'],
    ['tooling_to_journey', 'cara konekin check tooling ke case'],
    ['tooling_to_journey', 'cara menghubungkan check tooling ke journey'],
    ['tooling_to_journey', 'kenapa check tooling tidak bisa dihubungkan'],
    ['tooling_to_journey', 'check tooling ga nyambung ke assessment'],
    ['tooling_to_journey', 'cara link check tooling ke trial'],
    ['tooling_to_journey', 'tautkan check tooling ke case'],
    ['create_tooling', 'cara bikin check tooling'],
    ['tooling_cannot_sign', 'ga bisa ttd check tooling'],
    ['tooling_flow', 'flow check tooling gimana >> apa aja detailnya'],
    ['tooling_flow', 'flow check tooling gimana >> detailnya dong'],
    ['tooling_flow,tooling_to_journey', 'flow check tooling >> kenapa dia gak bisa konek'],
    ['tooling_to_journey', 'flow check tooling gimana >> cara konekin check tooling ke case'],
    ['app_flow', 'flow aplikasi ini gimana'],
    ['improvement_status', 'flow improvement gimana'],
    ['submit_review', 'cara submit review'],
    ['submit_review', 'cara kirim trial untuk review'],
    ['approve', 'siapa yang bisa approve'],
    ['approve_mixing', 'siapa yang bisa approve mixing'],
    ['approve_im', 'siapa yang bisa approve IM'],
    ['approve', 'siapa yang boleh approve trial'],
    ['attachments', 'cara upload foto'],
    ['attachments', 'cara upload foto trial'],
    ['report_summary', 'cara download pdf'],
    ['report_summary', 'cara download pdf trial'],
    ['edit_trial', 'kalau salah isi gimana'],
    ['what_is_qco', 'apa bedanya qco sama im'],
    ['mixing_status', 'flow mixing gimana'],
    ['trial_status', 'flow trial gimana'],
    ['what_is_qco', 'flow qco gimana'],
    ['im_status', 'flow im gimana'],
    ['ipc_flow_types', 'flow ipc gimana'],
    ['what_is_journey', 'flow journey gimana'],
    ['sign_line_config', 'flow line configuration gimana'],
]);

test('a question close to the manual offers those guides, not the general examples', function () {
    $user = User::factory()->create(['role' => 'Staff']);

    $reply = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'check tooling pakai stempel'])->assertOk()->assertJsonPath('intent', 'unknown');

    expect($reply->json('suggestions'))->not->toBeEmpty()->and(count($reply->json('suggestions')))->toBeLessThanOrEqual(5)
        ->and(implode(' ', $reply->json('suggestions')))->toContain('Check Tooling');
});
