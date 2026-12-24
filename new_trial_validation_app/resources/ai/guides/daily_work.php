<?php

// Source: PendingActions, ReviewController, ApprovalController, TrialPolicy, SaveDepartmentReview, SaveApprovalDecision, TrialOutcome,
// ImproveNextController, TrialReportController, ReportController, DashboardController, MonitoringController, Fortify, settings pages, bot-widget.tsx.
return [
    'my_work' => [
        'link' => 'my-work',
        'title' => ['id' => 'Pekerjaan Saya', 'en' => 'My Work', 'ko' => '내 업무'],
        'ask' => [
            'id' => ['Apa isi menu Pekerjaan Saya?', 'pekerjaan saya yang harus dikerjakan di mana', 'cara lihat tugas saya', 'apa itu menu perlu saya', 'angka merah di menu perlu saya'],
            'en' => ['What is on the My Work page?', 'where do I see my tasks', 'what is the Needs Me menu'],
            'ko' => ['내 업무 화면에는 무엇이 있나요?', '내 처리 대기 메뉴는 무엇인가요?'],
        ],
        'text' => [
            'id' => 'Pekerjaan Saya mengumpulkan semua dokumen yang menunggu tindakan Anda, yang paling lama menunggu di atas.',
            'en' => 'My Work collects every document that waits for your action, longest waiting first.',
            'ko' => '내 업무에는 사용자의 처리를 기다리는 모든 문서가 오래된 순서로 모여 있습니다.',
        ],
        'steps' => [
            'id' => [
                'Buka menu Pekerjaan Saya.',
                'Bila ada pilihan Perlu Dikerjakan dan Perlu Approval, pilih salah satu.',
                'Persempit dengan tombol Fillpack, Mixing, atau Project Tracker.',
                'Klik Tindak pada baris dokumen untuk membukanya.',
            ],
            'en' => [
                'Open the My Work menu.',
                'If you see To Do and To Approve, choose one of them.',
                'Narrow the list with Fillpack, Mixing or Project Tracker.',
                'Click Act on a row to open the document.',
            ],
            'ko' => [
                '내 업무 메뉴를 엽니다.',
                '내 업무와 승인 대기 선택이 보이면 하나를 고릅니다.',
                'Fillpack, Mixing, Project Tracker 버튼으로 목록을 좁힙니다.',
                '문서 행의 처리를 클릭해 문서를 엽니다.',
            ],
        ],
        'notes' => [
            'id' => ['Bagian "Sedang saya tunggu" berisi dokumen Anda yang sedang menunggu orang lain.', 'Menu Validasi > Perlu Saya khusus untuk trial dan Mixing yang perlu direview, disetujui, atau direvisi. Angka di menu adalah jumlah yang menunggu Anda.'],
            'en' => ['"Waiting on others" lists your own documents that wait for somebody else.', 'Validation > Needs Me is only for trials and Mixing to review, approve or revise. The number on the menu is how many wait for you.'],
            'ko' => ['"내가 기다리는 일"에는 다른 사람을 기다리는 본인 문서가 표시됩니다.', '검증 > 내 처리 대기는 검토, 승인, 수정이 필요한 트라이얼과 Mixing 전용입니다. 메뉴의 숫자는 대기 건수입니다.'],
        ],
        'related' => ['do_review', 'approve', 'revision'],
    ],

    'do_review' => [
        'link' => 'reviews.index',
        'title' => ['id' => 'Mengisi review departemen', 'en' => 'Do a department review', 'ko' => '부서 검토 작성'],
        'ask' => [
            'id' => ['Bagaimana cara review trial?', 'cara mengisi review departemen', 'mau kasih komentar review', 'gmn cara meninjau trial', 'trial yang perlu ditinjau di mana'],
            'en' => ['How do I review a trial?', 'submit my department review', 'where is pending review'],
            'ko' => ['트라이얼 검토는 어떻게 하나요?', '부서 검토 제출 방법'],
        ],
        'who' => [
            'id' => 'Reviewer yang ditunjuk pada trial. Bila tidak ada nama yang ditunjuk, reviewer dari departemen itu.',
            'en' => 'The reviewer named on the trial. If nobody is named, a reviewer of that department.',
            'ko' => '트라이얼에 지정된 검토자. 지정된 사람이 없으면 해당 부서의 검토자.',
        ],
        'steps' => [
            'id' => [
                'Buka menu Validasi > Perlu Saya, tab Perlu Ditinjau.',
                'Klik Tinjau & Review pada trial yang dituju.',
                'Baca data trial: hasil validasi, penimbangan, dan lampiran.',
                'Klik Ke form tindakan, atau gulir ke bagian Review Departemen Anda.',
                'Tulis komentar. Komentar wajib diisi.',
                'Klik Kirim Review.',
            ],
            'en' => [
                'Open Validation > Needs Me, tab Pending Review.',
                'Click Open & Review on the trial.',
                'Read the trial data: validation results, weighing and attachments.',
                'Click Go to the action form, or scroll to Your Department Review.',
                'Write your comment. It is required.',
                'Click Submit Review.',
            ],
            'ko' => [
                '검증 > 내 처리 대기 메뉴에서 검토 대기 탭을 엽니다.',
                '해당 트라이얼의 확인 및 검토를 클릭합니다.',
                '검증 결과, 계량, 첨부 파일 등 트라이얼 데이터를 확인합니다.',
                '작업 양식으로 이동을 클릭하거나 소속 부서 검토 항목까지 내려갑니다.',
                '의견을 작성합니다. 필수 항목입니다.',
                '검토 제출을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Review hanya bisa dikirim satu kali dan tidak bisa diubah lagi, jadi baca ulang sebelum mengirim.', 'Setelah semua departemen selesai, status menjadi Ready for Approval dan approver mendapat pemberitahuan.'],
            'en' => ['A review is sent once and cannot be changed afterwards, so read it again before you send it.', 'When every department is done, the status becomes Ready for Approval and the approver is notified.'],
            'ko' => ['검토는 한 번만 제출할 수 있고 이후 수정할 수 없으므로 제출 전에 다시 확인해 주세요.', '모든 부서가 완료하면 상태가 승인 대기로 바뀌고 승인자에게 알림이 갑니다.'],
        ],
        'related' => ['review_blocked', 'approve', 'report_summary'],
    ],

    'review_blocked' => [
        'link' => 'reviews.index',
        'title' => ['id' => 'Form review tidak muncul atau salah kirim', 'en' => 'Review form missing or sent by mistake', 'ko' => '검토 양식이 없거나 잘못 제출한 경우'],
        'ask' => [
            'id' => ['Kenapa form review tidak muncul?', 'tidak bisa review trial', 'komentar review salah kirim', 'cara edit review yang sudah dikirim', 'tombol kirim review tidak ada'],
            'en' => ['Why is the review form missing?', 'I sent the wrong review comment', 'cannot review this trial'],
            'ko' => ['검토 양식이 왜 안 보이나요?', '검토 의견을 잘못 제출했어요'],
        ],
        'text' => [
            'id' => 'Form review hanya muncul bila trial berstatus In Review dan giliran Anda belum selesai. Periksa hal berikut.',
            'en' => 'The review form only shows while the trial is In Review and your part is still open. Check these points.',
            'ko' => '검토 양식은 트라이얼이 검토 중 상태이고 본인 차례가 남아 있을 때만 표시됩니다. 다음을 확인해 주세요.',
        ],
        'steps' => [
            'id' => [
                'Anda sudah mengirim review: tertulis "Review Anda sudah selesai". Review hanya satu kali.',
                'Trial ditugaskan ke reviewer lain: hanya orang itu yang bisa mengisi.',
                'Anda yang menyiapkan trial: Anda tidak boleh mereview trial sendiri.',
                'Akun belum punya tim review: minta Super Admin mengaturnya di Hak Akses.',
                'Halaman terbuka dalam Mode lihat saja: klik Buka & lakukan tindakan.',
            ],
            'en' => [
                'You already sent your review. It is sent only once.',
                'The trial is assigned to another reviewer: only that person can fill it in.',
                'You prepared the trial: you may not review your own trial.',
                'Your account has no review team: ask a Super Admin to set it in Access Rights.',
                'The page is open in View-only mode: click Open and take action.',
            ],
            'ko' => [
                '이미 검토를 제출한 경우입니다. 검토는 한 번만 가능합니다.',
                '다른 검토자에게 배정된 트라이얼은 그 사람만 작성할 수 있습니다.',
                '본인이 작성한 트라이얼은 직접 검토할 수 없습니다.',
                '계정에 검토 팀이 없으면 Super Admin에게 접근 권한 설정을 요청합니다.',
                '조회 전용 모드로 열린 경우 열어서 작업하기를 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Salah menulis review? Hubungi approver. Bila approver memilih Need Revision, trial direview ulang dari awal.'],
            'en' => ['Wrong comment? Tell the approver. If the approver requests a revision, the trial is reviewed again from the start.'],
            'ko' => ['의견을 잘못 작성했다면 승인자에게 알려 주세요. 승인자가 수정 요청을 하면 처음부터 다시 검토합니다.'],
        ],
        'related' => ['do_review', 'approve', 'revision'],
    ],

    'approve' => [
        'link' => 'approvals.index',
        'title' => ['id' => 'Memberi keputusan approval', 'en' => 'Give an approval decision', 'ko' => '승인 결정하기'],
        'ask' => [
            'id' => ['Bagaimana cara approve trial?', 'cara menyetujui trial', 'cara reject trial', 'cara minta need revision ke pembuat trial', 'tanda tangan elektronik approval', 'trial yang perlu disetujui di mana', 'lihat trial yang menunggu approval saya', 'siapa yang bisa approve'],
            'en' => ['How do I approve a trial?', 'reject a trial', 'request revision on a trial', 'e-signature for approval', 'where are the trials waiting for my approval'],
            'ko' => ['트라이얼 승인은 어떻게 하나요?', '트라이얼 반려 방법', '전자 서명으로 승인'],
        ],
        'who' => [
            'id' => 'Approver yang ditunjuk pada trial, atau Admin. Bila tidak ada yang ditunjuk, salah satu approver di Approval Management. Tidak boleh untuk trial yang Anda siapkan sendiri.',
            'en' => 'The approver named on the trial, or an Admin. If nobody is named, any approver set in Approval Management. Never for a trial you prepared yourself.',
            'ko' => '트라이얼에 지정된 승인자 또는 Admin. 지정된 사람이 없으면 승인 관리에 설정된 승인자 중 한 명. 본인이 작성한 트라이얼은 불가합니다.',
        ],
        'steps' => [
            'id' => [
                'Buka menu Validasi > Perlu Saya, tab Perlu Disetujui.',
                'Klik Tinjau & Putuskan pada trial.',
                'Baca data trial dan semua komentar review.',
                'Di bagian Keputusan Approval klik Approve, Need Revision, atau Reject.',
                'Isi Komentar (wajib).',
                'Isi Kata Sandi Tanda Tangan Elektronik, yaitu password login Anda, lalu konfirmasi.',
            ],
            'en' => [
                'Open Validation > Needs Me, tab Pending Approval.',
                'Click Open & Decide on the trial.',
                'Read the trial data and all review comments.',
                'Under Approval Decision click Approve, Request Revision or Reject.',
                'Fill in the Comment (required).',
                'Fill in the E-Signature Password, which is your login password, and confirm.',
            ],
            'ko' => [
                '검증 > 내 처리 대기 메뉴에서 승인 대기 탭을 엽니다.',
                '해당 트라이얼의 확인 및 결정을 클릭합니다.',
                '트라이얼 데이터와 모든 검토 의견을 확인합니다.',
                '승인 결정 항목에서 승인, 수정 요청, 반려 중 하나를 클릭합니다.',
                '의견을 입력합니다(필수).',
                '전자 서명 비밀번호(로그인 비밀번호)를 입력하고 확인합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Approve: trial selesai. Reject: trial ditutup dan tidak bisa diubah lagi.', 'Need Revision: trial kembali ke pembuat, lalu semua departemen review ulang.', 'Keputusan tidak bisa dibatalkan, jadi periksa dulu sebelum konfirmasi.'],
            'en' => ['Approve: the trial is finished. Reject: the trial is closed and cannot be edited any more.', 'Request Revision: the trial goes back to its owner and every department reviews again.', 'A decision cannot be undone, so check before you confirm.'],
            'ko' => ['승인: 트라이얼이 완료됩니다. 반려: 트라이얼이 종료되어 더 이상 수정할 수 없습니다.', '수정 요청: 작성자에게 돌아가며 모든 부서가 다시 검토합니다.', '결정은 취소할 수 없으니 확인 전에 다시 살펴봐 주세요.'],
        ],
        'related' => ['approve_blocked', 'revision', 'trial_result'],
    ],

    'approve_blocked' => [
        'link' => 'approvals.index',
        'title' => ['id' => 'Tombol Approve tidak muncul', 'en' => 'The Approve button is missing', 'ko' => '승인 버튼이 보이지 않음'],
        'ask' => [
            'id' => ['Kenapa tombol approve tidak muncul?', 'tidak bisa approve trial', 'tertulis belum giliran anda', 'password e-signature salah', 'tombol approval hilang'],
            'en' => ['Why is the approve button missing?', 'cannot approve this trial', 'e-signature password is wrong'],
            'ko' => ['승인 버튼이 왜 안 보이나요?', '전자 서명 비밀번호가 틀렸다고 나와요'],
        ],
        'text' => [
            'id' => 'Tombol keputusan hanya muncul bila trial berstatus Ready for Approval dan Anda berhak memutuskan. Periksa hal berikut.',
            'en' => 'The decision buttons only show when the trial is Ready for Approval and you may decide. Check these points.',
            'ko' => '결정 버튼은 트라이얼이 승인 대기 상태이고 본인에게 권한이 있을 때만 표시됩니다. 다음을 확인해 주세요.',
        ],
        'steps' => [
            'id' => [
                'Status masih In Review: tunggu semua departemen selesai review.',
                'Muncul "Belum giliran Anda": approver yang ditunjuk adalah orang lain, namanya tertulis di pesan itu.',
                'Anda yang menyiapkan trial: approval harus dilakukan orang lain, termasuk bila Anda Admin.',
                'Halaman terbuka dalam Mode lihat saja: klik Buka & lakukan tindakan.',
                'Password e-signature salah: pakai password login akun Anda sendiri, perhatikan huruf besar dan kecil.',
            ],
            'en' => [
                'The status is still In Review: wait until every department has reviewed.',
                'Somebody else is the named approver: the message shows who it is.',
                'You prepared the trial: somebody else must approve it, even if you are an Admin.',
                'The page is open in View-only mode: click Open and take action.',
                'The e-signature password is wrong: use the login password of your own account and mind capital letters.',
            ],
            'ko' => [
                '아직 검토 중 상태이면 모든 부서의 검토가 끝날 때까지 기다립니다.',
                '다른 사람이 승인자로 지정된 경우 안내 문구에 이름이 표시됩니다.',
                '본인이 작성한 트라이얼은 Admin이라도 다른 사람이 승인해야 합니다.',
                '조회 전용 모드로 열린 경우 열어서 작업하기를 클릭합니다.',
                '전자 서명 비밀번호가 틀리면 본인 계정의 로그인 비밀번호를 대소문자에 맞게 입력합니다.',
            ],
        ],
        'related' => ['approve', 'forgot_password', 'monitor_trials'],
    ],

    'revision' => [
        'link' => 'my-work',
        'title' => ['id' => 'Memperbaiki trial Need Revision', 'en' => 'Fix a trial that needs revision', 'ko' => '수정 필요 트라이얼 처리'],
        'ask' => [
            'id' => ['Trial saya Need Revision, harus bagaimana?', 'cara revisi trial', 'trial dikembalikan approver', 'perlu revisi lalu kirim ulang', 'cara lihat alasan need revision'],
            'en' => ['My trial needs revision, what now?', 'how to revise a returned trial', 'resubmit after revision required'],
            'ko' => ['트라이얼이 수정 필요 상태인데 어떻게 하나요?', '수정 후 재제출 방법'],
        ],
        'who' => ['id' => 'Staff dan Admin.', 'en' => 'Staff and Admin.', 'ko' => 'Staff, Admin.'],
        'steps' => [
            'id' => [
                'Buka menu Validasi > Perlu Saya, tab Perlu Revisi.',
                'Klik kode trial dan baca komentar approver di bagian Keputusan Manager QAC.',
                'Klik Ubah Trial.',
                'Perbaiki data yang diminta, simpan, lalu teruskan sampai langkah terakhir, Tinjau & Kirim.',
                'Pilih lagi departemen, reviewer, dan approver.',
                'Klik Ajukan untuk Review.',
            ],
            'en' => [
                'Open Validation > Needs Me, tab Revision Required.',
                'Click the trial code and read the approver comment under Manager QAC Decision.',
                'Click Edit Trial.',
                'Fix what was asked, save, and continue to the last step, Review & Submit.',
                'Choose the departments, reviewers and approver again.',
                'Click Submit for Review.',
            ],
            'ko' => [
                '검증 > 내 처리 대기 메뉴에서 수정 필요 탭을 엽니다.',
                '트라이얼 코드를 클릭하고 Manager QAC 결정 항목에서 승인자 의견을 확인합니다.',
                '트라이얼 수정을 클릭합니다.',
                '요청된 내용을 고쳐 저장한 뒤 마지막 단계인 검토 및 제출까지 진행합니다.',
                '부서, 검토자, 승인자를 다시 선택합니다.',
                '검토 요청 제출을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Semua departemen yang dipilih akan review ulang, dan nomor revisi bertambah.', 'Trial yang berstatus Rejected tidak bisa direvisi lagi.'],
            'en' => ['Every department you choose reviews again, and the revision number goes up.', 'A Rejected trial cannot be revised any more.'],
            'ko' => ['선택한 모든 부서가 다시 검토하며 수정 차수가 올라갑니다.', '반려된 트라이얼은 더 이상 수정할 수 없습니다.'],
        ],
        'related' => ['submit_review', 'validation', 'my_work'],
    ],

    'trial_result' => [
        'link' => 'journey.index',
        'title' => ['id' => 'Arti hasil trial: Pass, Waiting Client, Fail', 'en' => 'Trial results: Pass, Waiting Client, Fail', 'ko' => '트라이얼 결과: Pass, 고객 회신 대기, Fail'],
        'ask' => [
            'id' => ['Apa arti hasil trial Pass dan Fail?', 'apa itu pass dengan approval client', 'kenapa hasil trial menunggu client', 'beda approved dan pass', 'sudah approved kok hasilnya fail'],
            'en' => ['What do the trial results Pass and Fail mean?', 'why is my trial result Waiting Client', 'difference between approved and pass'],
            'ko' => ['트라이얼 결과 Pass와 Fail은 무슨 뜻인가요?', '결과가 왜 고객 회신 대기인가요?'],
        ],
        'text' => [
            'id' => 'Status approval (Approved, Need Revision, Rejected) adalah keputusan approver. Hasil trial dihitung otomatis dari parameter validasi dan jawaban client.',
            'en' => 'The approval status (Approved, Revision Required, Rejected) is the approver\'s decision. The trial result is worked out from the validation parameters and the client\'s answer.',
            'ko' => '승인 상태(승인 완료, 수정 필요, 반려)는 승인자의 결정입니다. 트라이얼 결과는 검증 파라미터와 고객 회신으로 자동 계산됩니다.',
        ],
        'notes' => [
            'id' => [
                'Pass: trial Approved dan tidak ada parameter NOT OK.',
                'Pass dengan Approval Client: ada NOT OK, tetapi client menyatakan OK.',
                'Menunggu Client: ada NOT OK dan jawaban client belum dicatat.',
                'Fail: ada NOT OK dan client menjawab NOT OK.',
                'Menunggu hasil: trial belum Approved.',
            ],
            'en' => [
                'Pass: the trial is Approved and no parameter is NOT OK.',
                'Pass with Client Approval: something is NOT OK, but the client said OK.',
                'Waiting Client: something is NOT OK and no client answer is recorded yet.',
                'Fail: something is NOT OK and the client answered NOT OK.',
                'Awaiting result: the trial is not Approved yet.',
            ],
            'ko' => [
                'Pass: 승인 완료이며 NOT OK 파라미터가 없습니다.',
                '고객 승인 Pass: NOT OK가 있지만 고객이 OK라고 회신했습니다.',
                '고객 회신 대기: NOT OK가 있고 고객 회신이 아직 기록되지 않았습니다.',
                'Fail: NOT OK가 있고 고객이 NOT OK라고 회신했습니다.',
                '결과 대기: 아직 승인 완료되지 않은 트라이얼입니다.',
            ],
        ],
        'related' => ['client_decision', 'improve_next', 'approve'],
    ],

    'client_decision' => [
        'link' => 'journey.index',
        'title' => ['id' => 'Mencatat keputusan client', 'en' => 'Record the client decision', 'ko' => '고객 결정 기록'],
        'ask' => [
            'id' => ['Bagaimana cara mencatat keputusan client?', 'catat approval client', 'client sudah setuju trial NOT OK', 'tombol catat approval client tidak ada', 'cara ubah keputusan client'],
            'en' => ['How do I record the client decision?', 'record client approval on a trial', 'change the client decision'],
            'ko' => ['고객 결정은 어떻게 기록하나요?', '고객 승인 기록'],
        ],
        'who' => ['id' => 'RNI dan Admin.', 'en' => 'RNI and Admin.', 'ko' => 'RNI, Admin.'],
        'steps' => [
            'id' => [
                'Unggah bukti (STD, approval, atau statement letter) di Lampiran Tambahan pada laporan trial.',
                'Buka menu Product Journey dan pilih Journey produk itu.',
                'Buka tahap Trial Validation, lihat Linimasa.',
                'Klik Catat approval client pada percobaan yang dimaksud.',
                'Pilih Keputusan client: OK atau NOT OK, dan isi catatan bila ada.',
                'Klik Simpan.',
            ],
            'en' => [
                'Upload the evidence (STD, approval or statement letter) under Additional Attachments on the trial report.',
                'Open Product Journey and choose the Journey of that product.',
                'Open the Trial Validation stage and look at the Timeline.',
                'Click Record client approval on the right attempt.',
                'Choose the Client decision, OK or NOT OK, and add a note if you have one.',
                'Click Save.',
            ],
            'ko' => [
                '트라이얼 보고서의 추가 첨부 파일에 증빙(STD, 승인서, 확인서)을 업로드합니다.',
                '제품 여정 메뉴에서 해당 제품의 여정을 선택합니다.',
                'Trial Validation 단계를 열고 타임라인을 확인합니다.',
                '해당 시도에서 고객 승인 기록을 클릭합니다.',
                '고객 결정에서 OK 또는 NOT OK를 선택하고 필요하면 메모를 입력합니다.',
                '저장을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Tombol hanya muncul bila trial punya parameter NOT OK. Tanpa NOT OK, persetujuan client tidak diperlukan.', 'Keputusan OK ditolak bila trial belum punya lampiran.', 'Salah catat? Buka tombol yang sama, pilih keputusan lain atau Hapus keputusan.'],
            'en' => ['The button only shows when the trial has a NOT OK parameter. Without one, no client approval is needed.', 'An OK decision is refused while the trial has no attachment.', 'Made a mistake? Use the same button and choose another decision or Clear decision.'],
            'ko' => ['NOT OK 파라미터가 있는 트라이얼에만 버튼이 표시됩니다. NOT OK가 없으면 고객 승인이 필요 없습니다.', '트라이얼에 첨부 파일이 없으면 OK 결정을 저장할 수 없습니다.', '잘못 기록했다면 같은 버튼에서 다른 결정이나 결정 삭제를 선택합니다.'],
        ],
        'related' => ['trial_result', 'improve_next'],
    ],

    'improve_next' => [
        'link' => 'validation.improve-next.index',
        'title' => ['id' => 'Halaman Improve Next Batch', 'en' => 'The Improve Next Batch page', 'ko' => '다음 배치 개선 화면'],
        'ask' => [
            'id' => ['Apa itu Improve Next Batch?', 'cara pakai halaman improve next', 'buat improvement dari improve next batch', 'improve next kosong'],
            'en' => ['What is Improve Next Batch?', 'why is Improve Next empty'],
            'ko' => ['다음 배치 개선은 무엇인가요?', '다음 배치 개선 목록이 비어 있어요'],
        ],
        'text' => [
            'id' => 'Halaman ini berisi trial Approved yang punya parameter NOT OK tetapi disetujui client. Poin NOT OK itu perlu diperbaiki di batch berikutnya.',
            'en' => 'This page lists Approved trials with a NOT OK parameter that the client accepted. Those points should be improved in the next batch.',
            'ko' => 'NOT OK 파라미터가 있지만 고객이 승인한 트라이얼 목록입니다. 해당 항목은 다음 배치에서 개선해야 합니다.',
        ],
        'steps' => [
            'id' => [
                'Buka menu Validasi > Improve Next Batch.',
                'Cari dengan kode trial, produk, atau FG, atau pilih rentang tanggal Approved.',
                'Klik Buat Improvement pada baris trial.',
                'Periksa isian yang sudah terisi otomatis, lalu kirim.',
            ],
            'en' => [
                'Open Validation > Improve Next Batch.',
                'Search by trial code, product or FG, or choose an Approved date range.',
                'Click Create Improvement on the trial row.',
                'Check the pre-filled form and submit it.',
            ],
            'ko' => [
                '검증 > 다음 배치 개선 메뉴를 엽니다.',
                '트라이얼 코드, 제품, FG로 검색하거나 승인일 범위를 선택합니다.',
                '트라이얼 행의 개선 제안 만들기를 클릭합니다.',
                '자동으로 채워진 내용을 확인하고 제출합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Trial baru muncul di sini setelah keputusan client OK dicatat.', 'Akun Viewer tidak bisa membuat Improvement.'],
            'en' => ['A trial appears here only after the client\'s OK is recorded.', 'Viewer accounts cannot create an Improvement.'],
            'ko' => ['고객의 OK 결정이 기록된 후에만 목록에 표시됩니다.', 'Viewer 계정은 개선 제안을 만들 수 없습니다.'],
        ],
        'related' => ['client_decision', 'trial_result'],
    ],

    'report_summary' => [
        'link' => 'reports.trial-summary',
        'title' => ['id' => 'Unduh PDF atau Excel satu trial', 'en' => 'Download one trial as PDF or Excel', 'ko' => '트라이얼 한 건 PDF/Excel 다운로드'],
        'ask' => [
            'id' => ['Bagaimana cara unduh PDF trial?', 'cara cetak ringkasan laporan trial', 'export excel satu trial', 'print trial dengan foto lampiran', 'lihat detail satu trial', 'download pdf'],
            'en' => ['How do I download a trial as PDF?', 'export one trial to Excel', 'print the report summary with photos'],
            'ko' => ['트라이얼 PDF는 어떻게 다운로드하나요?', '트라이얼 Excel 내보내기'],
        ],
        'who' => ['id' => 'Semua yang bisa membuka trial itu.', 'en' => 'Everyone who can open that trial.', 'ko' => '해당 트라이얼을 열 수 있는 모든 사용자.'],
        'steps' => [
            'id' => [
                'Klik kode trial di daftar trial, atau Lihat Ringkasan di menu Laporan. Halaman Ringkasan Laporan terbuka.',
                'Untuk Excel, klik Ekspor Excel.',
                'Untuk PDF, klik Unduh PDF.',
                'Centang Lampiran bila foto ikut, dan Line Configuration Report bila perlu.',
                'Klik Unduh. PDF terbuka di tab baru.',
            ],
            'en' => [
                'Click the trial code in a trial list, or View Summary in the Reports menu. The Report Summary opens.',
                'For Excel, click Export to Excel.',
                'For PDF, click Download PDF.',
                'Tick Attachments to include photos, and the Line Configuration Report if you need it.',
                'Click Download. The PDF opens in a new tab.',
            ],
            'ko' => [
                '트라이얼 목록의 코드 또는 보고서 메뉴의 요약 보기를 클릭하면 보고서 요약이 열립니다.',
                'Excel은 Excel 내보내기를 클릭합니다.',
                'PDF는 PDF 다운로드를 클릭합니다.',
                '사진을 포함하려면 첨부 파일을, 필요하면 Line Configuration 보고서도 선택합니다.',
                '다운로드를 클릭하면 새 탭에서 PDF가 열립니다.',
            ],
        ],
        'notes' => [
            'id' => ['Lampiran berupa file PDF hanya ditulis namanya di dalam PDF laporan.', 'Setiap unduhan tercatat di Log Cetak Audit.', 'Tab baru tidak terbuka? Izinkan pop-up di browser Anda.'],
            'en' => ['Attachments that are PDF files are listed by name only.', 'Every download is recorded in the Audit Print Log.', 'No new tab? Allow pop-ups in your browser.'],
            'ko' => ['PDF 형식의 첨부 파일은 이름만 표시됩니다.', '모든 다운로드는 출력 감사 로그에 기록됩니다.', '새 탭이 열리지 않으면 브라우저에서 팝업을 허용해 주세요.'],
        ],
        'related' => ['list_reports', 'ai_summary'],
    ],

    'ai_summary' => [
        'link' => null,
        'title' => ['id' => 'Ringkasan AI di laporan trial', 'en' => 'AI summary on the trial report', 'ko' => '트라이얼 보고서의 AI 요약'],
        'ask' => [
            'id' => ['Bagaimana cara membuat ringkasan AI trial?', 'tulis ringkasan AI', 'tombol ringkasan AI tidak ada', 'ringkasan AI lama sekali'],
            'en' => ['How do I write an AI summary of a trial?', 'AI summary button missing'],
            'ko' => ['AI 요약은 어떻게 작성하나요?'],
        ],
        'who' => ['id' => 'Reviewer dan approver.', 'en' => 'Reviewers and approvers.', 'ko' => '검토자와 승인자.'],
        'steps' => [
            'id' => ['Klik kode trial untuk membuka Ringkasan Laporan.', 'Cari kartu Ringkasan trial.', 'Klik Tulis ringkasan AI, lalu tunggu. Bisa sampai 1-2 menit.'],
            'en' => ['Click the trial code to open the Report Summary.', 'Find the Trial summary card.', 'Click Write AI summary and wait. It can take 1-2 minutes.'],
            'ko' => ['트라이얼 코드를 클릭해 보고서 요약을 엽니다.', '트라이얼 요약 카드를 찾습니다.', 'AI 요약 작성을 클릭하고 기다립니다. 1~2분 걸릴 수 있습니다.'],
        ],
        'notes' => [
            'id' => ['Ringkasan AI hanya membantu membaca. Keputusan tetap berdasarkan data trial.', 'Bila tombolnya tidak ada, fitur AI sedang dimatikan. Bila AI sedang sibuk, coba lagi sebentar.'],
            'en' => ['The AI summary only helps you read. Decide on the trial data itself.', 'If the button is missing, the AI feature is switched off. If the AI is busy, try again shortly.'],
            'ko' => ['AI 요약은 참고용입니다. 결정은 트라이얼 데이터를 기준으로 해 주세요.', '버튼이 없으면 AI 기능이 꺼져 있는 상태입니다. AI가 사용 중이면 잠시 후 다시 시도해 주세요.'],
        ],
        'related' => ['report_summary', 'do_review', 'approve'],
    ],

    'list_reports' => [
        'link' => 'reports.index',
        'title' => ['id' => 'Menu Laporan', 'en' => 'The Reports menu', 'ko' => '보고서 메뉴'],
        'ask' => [
            'id' => ['Laporan apa saja yang ada?', 'cara unduh laporan semua trial', 'laporan trial approved bulan ini', 'laporan trial rejected di mana', 'laporan review departemen', 'log cetak audit'],
            'en' => ['Which reports are there?', 'download the approved report', 'department review report', 'audit print log'],
            'ko' => ['어떤 보고서가 있나요?', '승인 완료 보고서 다운로드', '출력 감사 로그'],
        ],
        'steps' => [
            'id' => [
                'Buka menu Validasi > Laporan.',
                'Pilih laporan: Approved, Rejected, Ringkasan Trial, Review Departemen, atau Log Cetak Audit.',
                'Di Laporan Ringkasan Trial, isi filter (tanggal, status, packaging type, scope, mesin, produk) lalu klik Cari.',
                'Klik Unduh PDF.',
            ],
            'en' => [
                'Open Validation > Reports.',
                'Choose a report: Approved, Rejected, Trial Summary, Department Review or Audit Print Log.',
                'In the Trial Summary Report, fill in the filters (date, status, packaging type, scope, machine, product) and click Search.',
                'Click Download PDF.',
            ],
            'ko' => [
                '검증 > 보고서 메뉴를 엽니다.',
                '승인 완료, 반려, 트라이얼 요약, 부서별 검토, 출력 감사 로그 중 하나를 선택합니다.',
                '트라이얼 요약 보고서에서는 필터(날짜, 상태, 포장 유형, 범위, 설비, 제품)를 입력하고 검색을 클릭합니다.',
                'PDF 다운로드를 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['PDF berisi semua baris, bukan hanya halaman yang tampil. Untuk Ringkasan Trial, isinya mengikuti filter.', 'Isi laporan mengikuti hak akses Anda.', 'Excel hanya tersedia per trial, dari halaman Ringkasan Laporan trial itu.'],
            'en' => ['The PDF holds all rows, not only the page you see. The Trial Summary PDF follows your filters.', 'What you see depends on your access.', 'Excel is available per trial only, on the Report Summary of that trial.'],
            'ko' => ['PDF에는 현재 페이지가 아닌 전체 행이 포함됩니다. 트라이얼 요약은 필터를 따릅니다.', '보고서 내용은 사용자의 권한에 따라 다릅니다.', 'Excel은 각 트라이얼의 보고서 요약 화면에서만 가능합니다.'],
        ],
        'related' => ['report_summary', 'use_dashboard'],
    ],

    'use_dashboard' => [
        'link' => 'dashboard',
        'title' => ['id' => 'Membaca Dashboard', 'en' => 'Read the Dashboard', 'ko' => '대시보드 보는 법'],
        'ask' => [
            'id' => ['Bagaimana cara membaca Dashboard?', 'cara ganti periode dashboard', 'filter bulan di dashboard', 'klik grafik dashboard untuk lihat SKU', 'angka dashboard beda dengan daftar'],
            'en' => ['How do I read the Dashboard?', 'change the dashboard period', 'see the SKUs behind a dashboard chart'],
            'ko' => ['대시보드는 어떻게 보나요?', '대시보드 기간 변경'],
        ],
        'steps' => [
            'id' => [
                'Buka menu Dashboard.',
                'Pilih tab Project Tracker, Fillpack, atau Mixing.',
                'Pilih periode di kanan atas, misalnya Bulan ini, Pilih bulan..., atau Rentang tanggal... lalu Terapkan.',
                'Klik kartu angka untuk membuka daftarnya.',
                'Klik kategori pada grafik untuk melihat daftar SKU di balik angka itu.',
            ],
            'en' => [
                'Open the Dashboard menu.',
                'Choose the tab Project Tracker, Fillpack or Mixing.',
                'Choose the period at the top right, for example This month, Pick a month..., or Date range... and Apply.',
                'Click a number card to open its list.',
                'Click a category in a chart to see the SKUs behind that number.',
            ],
            'ko' => [
                '대시보드 메뉴를 엽니다.',
                'Project Tracker, Fillpack, Mixing 탭 중 하나를 선택합니다.',
                '오른쪽 위에서 기간을 선택합니다(예: 이번 달, 월 선택..., 기간 지정... 후 적용).',
                '숫자 카드를 클릭하면 해당 목록이 열립니다.',
                '차트의 항목을 클릭하면 해당 SKU 목록을 볼 수 있습니다.',
            ],
        ],
        'notes' => [
            'id' => ['Periode menghitung trial dari tanggal dibuat. Filter di atas tabel hanya menyaring tabel, memakai tanggal validasi, sehingga jumlahnya bisa berbeda.', 'Angka mengikuti hak akses Anda, jadi bisa berbeda antar pengguna.'],
            'en' => ['The period counts trials by the date they were created. The filter above the table only narrows the table, by validation date, so the totals can differ.', 'Numbers follow your access, so two users may see different totals.'],
            'ko' => ['기간은 트라이얼 생성일 기준입니다. 표 위의 필터는 검증 날짜 기준으로 표만 좁히므로 건수가 다를 수 있습니다.', '숫자는 권한에 따라 달라 사용자마다 다를 수 있습니다.'],
        ],
        'related' => ['monitor_trials', 'list_reports', 'my_work'],
    ],

    'monitor_trials' => [
        'link' => 'monitoring.index',
        'title' => ['id' => 'Halaman Trial & Mixing: pantau semua trial', 'en' => 'The Trial & Mixing page: monitor all trials', 'ko' => 'Trial & Mixing 화면: 전체 트라이얼 현황'],
        'ask' => [
            'id' => ['Halaman Trial & Mixing untuk apa?', 'pantau semua trial aktif di Trial & Mixing', 'departemen mana yang paling banyak menahan trial', 'arti warna merah tanpa aktivitas', 'apa itu pemantauan proses'],
            'en' => ['What is the Trial & Mixing page for?', 'monitor all active trials', 'which department holds up the most trials'],
            'ko' => ['Trial & Mixing 화면은 무엇인가요?', '진행 중인 전체 트라이얼 현황'],
        ],
        'who' => ['id' => 'Semua pengguna, hanya melihat.', 'en' => 'Everyone, view only.', 'ko' => '모든 사용자(조회 전용).'],
        'steps' => [
            'id' => [
                'Buka menu Validasi > Trial & Mixing, tab Fillpack.',
                'Pilih Seluruh Trial untuk semua trial aktif, atau Pemantauan Proses.',
                'Cari kode trial atau produk, atau pakai filter Status dan Menunggu.',
                'Kolom Menunggu menunjukkan siapa yang sedang ditunggu.',
                'Tabel "Trial paling banyak tertahan di" menunjukkan pihak yang paling banyak ditunggu. Klik barisnya untuk rincian.',
            ],
            'en' => [
                'Open Validation > Trial & Mixing, tab Fillpack.',
                'Choose All Trials for every active trial, or Process Tracking.',
                'Search the trial code or product, or use the Status and Waiting on filters.',
                'The Waiting on column shows who the trial waits for.',
                '"Where most trials are held up" shows who most trials wait for. Click a row for the details.',
            ],
            'ko' => [
                '검증 > Trial & Mixing 메뉴에서 Fillpack 탭을 엽니다.',
                '진행 중인 전체 트라이얼은 전체 트라이얼, 또는 프로세스 추적을 선택합니다.',
                '트라이얼 코드나 제품으로 검색하거나 상태, 대기 대상 필터를 사용합니다.',
                '대기 대상 열에 현재 누구를 기다리는지 표시됩니다.',
                '"트라이얼이 가장 많이 지연된 곳"에서 행을 클릭하면 자세한 내용을 볼 수 있습니다.',
            ],
        ],
        'notes' => [
            'id' => ['Kolom Tanpa Aktivitas: kuning mulai 14 hari, merah mulai 30 hari.', 'Trial yang sudah Approved atau Rejected tidak ada di sini. Lihat di menu Laporan.', 'Tab Mixing dan Aktivitas Batch Pertama memantau Mixing.'],
            'en' => ['The Idle column turns yellow from 14 days and red from 30 days.', 'Approved or Rejected trials are not here. Find them under Reports.', 'The Mixing and 1st Batch Activity tabs follow Mixing.'],
            'ko' => ['무활동 기간은 14일부터 노란색, 30일부터 빨간색입니다.', '승인 완료 또는 반려된 트라이얼은 보고서 메뉴에서 확인합니다.', 'Mixing과 1차 배치 활동 탭은 Mixing 현황용입니다.'],
        ],
        'related' => ['my_work', 'use_dashboard', 'list_reports'],
    ],

    'login_problem' => [
        'link' => null,
        'title' => ['id' => 'Tidak bisa login', 'en' => 'Cannot log in', 'ko' => '로그인이 안 될 때'],
        'ask' => [
            'id' => ['Kenapa saya tidak bisa login?', 'gagal login terus', 'akun nonaktif tidak bisa login', 'login ditolak padahal benar', 'minta aktifkan login lagi'],
            'en' => ['Why can I not log in?', 'login keeps failing', 'my login was deactivated'],
            'ko' => ['로그인이 왜 안 되나요?', '로그인 계정이 비활성화되었어요'],
        ],
        'steps' => [
            'id' => [
                'Periksa alamat email dan password. Tekan ikon mata untuk melihat password yang diketik.',
                'Sudah salah beberapa kali? Tunggu 1 menit, lalu coba lagi.',
                'Lupa password? Klik Lupa password? di halaman login.',
                'Masih gagal? Akun mungkin nonaktif. Minta Admin membuka Pengguna lalu mengaktifkan akun Anda.',
            ],
            'en' => [
                'Check your email address and password. Press the eye icon to see the password you typed.',
                'Several wrong tries? Wait 1 minute and try again.',
                'Password forgotten? Click Forgot your password? on the login page.',
                'Still refused? Your account may be inactive. Ask an Admin to reactivate it under Users.',
            ],
            'ko' => [
                '이메일 주소와 비밀번호를 확인합니다. 눈 아이콘을 누르면 입력한 비밀번호가 보입니다.',
                '여러 번 틀렸다면 1분 후 다시 시도합니다.',
                '비밀번호를 잊었다면 로그인 화면의 비밀번호를 잊으셨습니까?를 클릭합니다.',
                '그래도 안 되면 계정이 비활성 상태일 수 있습니다. Admin에게 사용자 메뉴에서 다시 활성화를 요청합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Akun yang lama tidak dipakai (biasanya 30 hari) dinonaktifkan otomatis. Data Anda tetap aman.', 'Pesan untuk akun nonaktif sama dengan pesan password salah.'],
            'en' => ['An account that is not used for a while (normally 30 days) is switched off automatically. Your data is safe.', 'An inactive account shows the same message as a wrong password.'],
            'ko' => ['일정 기간(보통 30일) 사용하지 않은 계정은 자동으로 비활성화됩니다. 데이터는 유지됩니다.', '비활성 계정도 비밀번호 오류와 같은 메시지가 표시됩니다.'],
        ],
        'related' => ['forgot_password', 'change_password'],
    ],

    'forgot_password' => [
        'link' => null,
        'title' => ['id' => 'Lupa password', 'en' => 'Forgot password', 'ko' => '비밀번호를 잊은 경우'],
        'ask' => [
            'id' => ['Saya lupa password, bagaimana?', 'lupa sandi', 'reset password lewat email', 'email reset password tidak datang'],
            'en' => ['I forgot my password', 'reset password link by email'],
            'ko' => ['비밀번호를 잊어버렸어요', '비밀번호 재설정'],
        ],
        'steps' => [
            'id' => [
                'Di halaman login, klik Lupa password?',
                'Isi alamat email akun Anda.',
                'Klik Kirim tautan pengaturan ulang password.',
                'Buka email Anda, juga folder spam, dan klik tautannya.',
                'Isi password baru dan Konfirmasi password, lalu klik Atur ulang password.',
            ],
            'en' => [
                'On the login page, click Forgot your password?',
                'Fill in the email address of your account.',
                'Click Email password reset link.',
                'Open your mailbox, also the spam folder, and click the link.',
                'Fill in the new password and Confirm password, then click Reset password.',
            ],
            'ko' => [
                '로그인 화면에서 비밀번호를 잊으셨습니까?를 클릭합니다.',
                '계정 이메일 주소를 입력합니다.',
                '비밀번호 재설정 링크 발송을 클릭합니다.',
                '메일함(스팸함 포함)에서 링크를 클릭합니다.',
                '새 비밀번호와 비밀번호 확인을 입력하고 비밀번호 재설정을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Email tidak datang? Minta Admin mengisi password baru untuk Anda di menu Pengguna.', 'Password baru ini juga dipakai untuk tanda tangan elektronik.'],
            'en' => ['No email? Ask an Admin to set a new password for you under Users.', 'The new password is also your e-signature password.'],
            'ko' => ['메일이 오지 않으면 Admin에게 사용자 메뉴에서 새 비밀번호 설정을 요청합니다.', '새 비밀번호는 전자 서명에도 사용됩니다.'],
        ],
        'related' => ['login_problem', 'change_password'],
    ],

    'change_password' => [
        'link' => 'security.edit',
        'title' => ['id' => 'Mengganti password', 'en' => 'Change your password', 'ko' => '비밀번호 변경'],
        'ask' => [
            'id' => ['Bagaimana cara ganti password?', 'ubah sandi akun saya', 'password baru ditolak', 'syarat password baru'],
            'en' => ['How do I change my password?', 'new password rules'],
            'ko' => ['비밀번호는 어떻게 변경하나요?'],
        ],
        'steps' => [
            'id' => [
                'Klik nama Anda di bagian bawah menu kiri, lalu klik Pengaturan.',
                'Pilih Keamanan.',
                'Isi Password saat ini, Password baru, dan Konfirmasi password.',
                'Klik Simpan.',
            ],
            'en' => [
                'Click your name at the bottom of the left menu, then Settings.',
                'Choose Security.',
                'Fill in Current password, New password and Confirm password.',
                'Click Save.',
            ],
            'ko' => [
                '왼쪽 메뉴 아래의 이름을 클릭한 뒤 설정을 클릭합니다.',
                '보안을 선택합니다.',
                '현재 비밀번호, 새 비밀번호, 비밀번호 확인을 입력합니다.',
                '저장을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Password baru minimal 12 karakter, berisi huruf besar, huruf kecil, angka, dan simbol, serta bukan password yang pernah bocor.', 'Tanda tangan elektronik ikut memakai password baru ini.'],
            'en' => ['A new password needs at least 12 characters with capital and small letters, a number and a symbol, and must not be a known leaked password.', 'Your e-signature uses the new password too.'],
            'ko' => ['새 비밀번호는 12자 이상이며 대문자, 소문자, 숫자, 기호를 포함해야 하고 유출된 적이 없는 것이어야 합니다.', '전자 서명에도 새 비밀번호가 사용됩니다.'],
        ],
        'related' => ['forgot_password', 'edit_profile'],
    ],

    'edit_profile' => [
        'link' => 'profile.edit',
        'title' => ['id' => 'Mengubah profil: nama dan email', 'en' => 'Edit your profile: name and email', 'ko' => '프로필(이름, 이메일) 변경'],
        'ask' => [
            'id' => ['Bagaimana cara ubah profil saya?', 'ganti nama di profil', 'ganti alamat email profil', 'ubah departemen atau role saya'],
            'en' => ['How do I edit my profile?', 'change my name on the profile'],
            'ko' => ['프로필은 어떻게 변경하나요?'],
        ],
        'steps' => [
            'id' => ['Klik nama Anda di bagian bawah menu kiri, lalu klik Pengaturan.', 'Pilih Profil.', 'Ubah Nama, lalu klik Simpan.'],
            'en' => ['Click your name at the bottom of the left menu, then Settings.', 'Choose Profile.', 'Change your Name and click Save.'],
            'ko' => ['왼쪽 메뉴 아래의 이름을 클릭한 뒤 설정을 클릭합니다.', '프로필을 선택합니다.', '이름을 변경하고 저장을 클릭합니다.'],
        ],
        'notes' => [
            'id' => ['Jangan mengganti alamat email tanpa bertanya ke Admin. Email dipakai untuk login dan untuk mengenali trial milik Anda.', 'Role dan departemen hanya bisa diubah Admin.', 'Tombol Hapus akun membuat Anda tidak bisa login lagi.'],
            'en' => ['Do not change the email address without asking an Admin. It is your login and it marks which trials are yours.', 'Only an Admin can change your role and department.', 'Delete account means you can no longer log in.'],
            'ko' => ['이메일 주소는 Admin과 상의 없이 변경하지 마세요. 로그인과 본인 트라이얼 구분에 사용됩니다.', '역할과 부서는 Admin만 변경할 수 있습니다.', '계정 삭제를 누르면 더 이상 로그인할 수 없습니다.'],
        ],
        'related' => ['change_password', 'language_theme'],
    ],

    'language_theme' => [
        'link' => 'appearance.edit',
        'title' => ['id' => 'Ganti bahasa dan tampilan gelap', 'en' => 'Switch language and dark mode', 'ko' => '언어 및 다크 모드 변경'],
        'ask' => [
            'id' => ['Bagaimana cara ganti bahasa?', 'ubah ke bahasa Korea', 'tampilan gelap atau terang', 'mode dark'],
            'en' => ['How do I change the language?', 'switch to dark mode'],
            'ko' => ['언어는 어떻게 바꾸나요?', '다크 모드 설정'],
        ],
        'steps' => [
            'id' => [
                'Bahasa: klik ID, EN, atau 한국어 di kanan atas halaman. Tombol ini juga ada di halaman login.',
                'Tampilan: klik nama Anda di bagian bawah menu kiri, lalu Pengaturan > Tampilan.',
                'Pilih Terang, Gelap, atau Sistem.',
            ],
            'en' => [
                'Language: click ID, EN or 한국어 at the top right. The login page has these buttons too.',
                'Theme: click your name at the bottom of the left menu, then Settings > Appearance.',
                'Choose Light, Dark or System.',
            ],
            'ko' => [
                '언어: 화면 오른쪽 위에서 ID, EN, 한국어 중 하나를 클릭합니다. 로그인 화면에도 있습니다.',
                '화면: 왼쪽 메뉴 아래의 이름을 클릭한 뒤 설정 > 화면 표시를 엽니다.',
                '라이트, 다크, 시스템 설정 중 하나를 선택합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Pilihan disimpan per browser. Data yang diketik orang, seperti komentar, tidak diterjemahkan.'],
            'en' => ['The choice is kept per browser. Text typed by people, such as comments, is not translated.'],
            'ko' => ['선택은 브라우저별로 저장됩니다. 의견처럼 사용자가 입력한 내용은 번역되지 않습니다.'],
        ],
        'related' => ['edit_profile', 'use_bot'],
    ],

    'notifications' => [
        'link' => 'my-work',
        'title' => ['id' => 'Notifikasi dan email otomatis', 'en' => 'Notifications and automatic emails', 'ko' => '알림과 자동 이메일'],
        'ask' => [
            'id' => ['Bagaimana cara melihat notifikasi?', 'ikon lonceng itu apa', 'email otomatis dikirim kapan', 'kenapa tidak dapat email notifikasi'],
            'en' => ['How do I see my notifications?', 'what is the bell icon', 'when are automatic emails sent'],
            'ko' => ['알림은 어디서 확인하나요?', '종 아이콘은 무엇인가요?'],
        ],
        'text' => [
            'id' => 'Ikon lonceng di kanan atas menunjukkan jumlah pekerjaan yang menunggu Anda. Klik lonceng, lalu klik salah satu baris atau Buka Pekerjaan Saya.',
            'en' => 'The bell at the top right shows how many things wait for you. Click it, then click a line or Open My Work.',
            'ko' => '오른쪽 위의 종 아이콘은 처리할 일의 건수를 보여 줍니다. 클릭한 뒤 항목이나 내 업무 열기를 클릭합니다.',
        ],
        'notes' => [
            'id' => [
                'Email otomatis dikirim saat trial perlu Anda review, saat trial siap Anda setujui, dan saat Line Configuration perlu tanda tangan atau dikembalikan.',
                'Hasil keputusan (Approved, Need Revision, Rejected) tidak dikirim lewat email. Cek status trial atau Pekerjaan Saya.',
                'Email tidak masuk? Cek folder spam, lalu pastikan alamat email akun Anda benar.',
            ],
            'en' => [
                'Emails are sent when a trial needs your review, when a trial is ready for your approval, and when a Line Configuration needs your signature or is returned.',
                'The decision itself (Approved, Revision Required, Rejected) is not emailed. Check the trial status or My Work.',
                'No email? Look in the spam folder and check that your account has the right address.',
            ],
            'ko' => [
                '트라이얼 검토가 필요할 때, 승인할 차례일 때, 라인 구성에 서명이 필요하거나 반송되었을 때 이메일이 발송됩니다.',
                '결정 결과(승인 완료, 수정 필요, 반려)는 이메일로 발송되지 않습니다. 트라이얼 상태나 내 업무를 확인합니다.',
                '메일이 없으면 스팸함과 계정의 이메일 주소를 확인합니다.',
            ],
        ],
        'related' => ['my_work', 'monitor_trials'],
    ],

    'getting_started' => [
        'link' => 'my-work',
        'title' => ['id' => 'Mulai memakai aplikasi (pengguna baru)', 'en' => 'Getting started (new users)', 'ko' => '처음 사용하는 분을 위한 안내'],
        'ask' => [
            'id' => ['Saya baru pertama pakai aplikasi ini, mulai dari mana?', 'saya orang baru, apa yang harus saya kerjakan', 'belum paham aplikasinya, tolong ajari dari awal', 'pengenalan aplikasi untuk karyawan baru'],
            'en' => ['I am new here, where do I start?', 'introduction to the app for new users'],
            'ko' => ['처음 사용하는데 어디서 시작하나요?'],
        ],
        'text' => [
            'id' => 'Aplikasi ini mencatat validasi produk, dari penilaian awal, trial, sampai standar mutunya. Yang Anda kerjakan mengikuti tim Anda, dan semua yang menunggu Anda terkumpul di Pekerjaan Saya.',
            'en' => 'This app records the validation of a product, from the first assessment and the trials to its quality standard. What you do depends on your team, and everything that waits for you is collected in My Work.',
            'ko' => '이 앱은 최초 평가와 트라이얼부터 품질 기준서까지 제품 검증 과정을 기록합니다. 할 일은 소속 팀에 따라 다르며, 처리할 일은 모두 내 업무에 모입니다.',
        ],
        'steps' => [
            'id' => [
                'Buka menu Ringkasan > Pekerjaan Saya dan lihat apakah ada dokumen yang menunggu Anda.',
                'Klik Tindak pada baris dokumen, lalu kerjakan yang diminta di halaman itu.',
                'Buka menu Ringkasan > Product Journey untuk melihat sudah sampai mana sebuah produk.',
                'Bingung? Tanyakan ke asisten ini dengan bahasa sehari-hari.',
            ],
            'en' => [
                'Open Overview > My Work and see whether a document waits for you.',
                'Click Act on a row and do what that page asks for.',
                'Open Overview > Product Journey to see how far a product has come.',
                'Not sure? Ask this assistant in everyday words.',
            ],
            'ko' => [
                '개요 > 내 업무 메뉴를 열어 처리할 문서가 있는지 확인합니다.',
                '문서 행의 처리를 클릭하고 해당 페이지에서 요청하는 작업을 합니다.',
                '개요 > 제품 여정 메뉴에서 제품이 어느 단계까지 왔는지 확인합니다.',
                '잘 모르겠으면 이 어시스턴트에게 평소 말투로 물어보세요.',
            ],
        ],
        'notes' => [
            'id' => [
                'Staff: membuat dan mengisi trial. PIE: Assessment, jadwal, dan project. PRNI dan RNI: kartu Risk Assessment dan Check Tooling. QA: QCO dan IM. PPIC: mengonfirmasi jadwal.',
                'Reviewer dan approver: buka Validasi > Perlu Saya.',
                'Menu yang tidak muncul berarti belum menjadi akses akun Anda.',
            ],
            'en' => [
                'Staff: make and fill in trials. PIE: Assessments, schedule and projects. PRNI and RNI: Risk Assessment cards and Check Tooling. QA: QCO and IM. PPIC: confirm the schedule.',
                'Reviewers and approvers: open Validation > Needs Me.',
                'A menu you do not see is not part of your account\'s access.',
            ],
            'ko' => [
                'Staff: 트라이얼 작성. PIE: Assessment, 일정, 프로젝트. PRNI와 RNI: 리스크 평가 카드와 Check Tooling. QA: QCO와 IM. PPIC: 일정 확정.',
                '검토자와 승인자: 검증 > 내 처리 대기 메뉴를 엽니다.',
                '보이지 않는 메뉴는 계정에 권한이 없는 메뉴입니다.',
            ],
        ],
        'related' => ['app_flow', 'my_work', 'use_bot'],
    ],

    'app_flow' => [
        'link' => 'journey.index',
        'title' => ['id' => 'Alur kerja aplikasi dari awal sampai akhir', 'en' => 'The whole workflow from start to end', 'ko' => '처음부터 끝까지 전체 업무 흐름'],
        'ask' => [
            'id' => ['Bagaimana alur aplikasi ini dari awal sampai akhir?', 'urutan proses validasi produk dari awal', 'jelaskan flow aplikasi secara lengkap', 'setelah trial selesai lanjut ke mana', 'alur kerja keseluruhan'],
            'en' => ['What is the whole workflow from start to end?', 'explain the full process of the app', 'what happens after the trial is finished'],
            'ko' => ['처음부터 끝까지 업무 흐름이 어떻게 되나요?', '전체 프로세스를 설명해 주세요'],
        ],
        'text' => [
            'id' => 'Satu produk memiliki satu Product Journey. Semua dokumennya tertaut di sana.',
            'en' => 'One product has one Product Journey. All its documents are linked there.',
            'ko' => '제품 하나에 제품 여정 하나가 있으며 모든 문서가 그곳에 연결됩니다.',
        ],
        'steps' => [
            'id' => [
                'Mulai: PIE membuat Validation Assessment, atau QA mengisi Form QCO. Journey terbentuk otomatis.',
                'Risk Assessment: PRNI, RNI, dan PIE mengisi kartunya, lalu PIE mengonfirmasi risiko akhir.',
                'Jadwal: PIE meminta minggu trial di Validation Plan, lalu PPIC mengonfirmasi.',
                'Trial: Staff mengisi trial (header, validasi, timbangan, foto), lalu mengajukannya untuk review.',
                'Review dan approval: departemen memberi review, lalu approver memutuskan.',
                'Instruksi Mutu (IM): QA menyusun dan mengesahkan standar mutu produknya.',
                'IPC: mutu produksi diperiksa per batch di aplikasi IPC.',
                'Quality Surveillance: bila ada masalah mutu, PIE atau QA membuka feedback loop.',
            ],
            'en' => [
                'Start: PIE makes a Validation Assessment, or QA fills in the QCO form. The Journey is made automatically.',
                'Risk Assessment: PRNI, RNI and PIE fill in their cards, then PIE confirms the final risk.',
                'Schedule: PIE asks for a trial week in the Validation Plan and PPIC confirms it.',
                'Trial: Staff fills in the trial (header, validation, weighing, photos) and submits it for review.',
                'Review and approval: the departments review, then the approver decides.',
                'Quality Instruction (IM): QA prepares and approves the quality standard of the product.',
                'IPC: production quality is checked per batch in the IPC app.',
                'Quality Surveillance: when there is a quality problem, PIE or QA opens a feedback loop.',
            ],
            'ko' => [
                '시작: PIE가 검증 사전평가(Assessment)를 작성하거나 QA가 QCO 양식을 작성합니다. 저니가 자동으로 생성됩니다.',
                '리스크 평가: PRNI, RNI, PIE가 카드를 작성하고 PIE가 최종 리스크를 확정합니다.',
                '일정: PIE가 Validation Plan에서 트라이얼 주를 요청하고 PPIC가 확정합니다.',
                '트라이얼: Staff가 기본 정보, 검증, 계량, 사진을 작성하고 검토를 요청합니다.',
                '검토와 승인: 부서가 검토한 뒤 승인자가 결정합니다.',
                '품질 지침(IM): QA가 제품의 품질 기준서를 작성하고 승인합니다.',
                'IPC: 생산 품질을 IPC 앱에서 배치별로 점검합니다.',
                'Quality Surveillance: 품질 문제가 있으면 PIE 또는 QA가 피드백 루프를 엽니다.',
            ],
        ],
        'notes' => [
            'id' => ['Posisi sebuah produk terlihat di halaman Journey-nya. Tanyakan juga ke asisten, misalnya "PJ-NPD-2612-001 sudah sampai mana?".'],
            'en' => ['The Journey page shows how far a product has come. You can also ask the assistant, for example "How far is PJ-NPD-2612-001?".'],
            'ko' => ['제품의 현재 단계는 저니 페이지에서 확인할 수 있습니다. 어시스턴트에게 "PJ-NPD-2612-001은 어디까지 진행됐나요?"처럼 물어봐도 됩니다.'],
        ],
        'related' => ['what_is_journey', 'start_journey', 'create_trial'],
    ],

    'use_bot' => [
        'link' => null,
        'title' => ['id' => 'Memakai Asisten Trial', 'en' => 'Use the Trial Assistant', 'ko' => '트라이얼 어시스턴트 사용법'],
        'ask' => [
            'id' => ['Asisten ini bisa apa saja?', 'cara pakai chatbot', 'contoh pertanyaan untuk asisten', 'mulai percakapan baru di chatbot', 'apakah chatbot bisa input data', 'isi data lewat chat'],
            'en' => ['What can the assistant do?', 'how to use the chatbot', 'can the chatbot enter data for me'],
            'ko' => ['어시스턴트는 무엇을 할 수 있나요?', '챗봇 사용법'],
        ],
        'text' => [
            'id' => 'Asisten menjawab cara memakai aplikasi dan mencarikan data: trial, Mixing, Assessment, Check Tooling, project, IM, QCO, FG, customer, mesin, dan IPC. Asisten juga bisa membantu mengisi lewat tanya jawab: customer baru, brand baru, usulan improvement, dan hasil timbangan trial.',
            'en' => 'The assistant explains how to use the app and looks up data: trials, Mixing, Assessments, Check Tooling, projects, IM, QCO, FG, customers, machines and IPC. It can also fill in some data with you by asking questions: a new customer, a new brand, an improvement idea and the weighing results of a trial.',
            'ko' => '어시스턴트는 앱 사용법을 안내하고 트라이얼, Mixing, Assessment, Check Tooling, 프로젝트, IM, QCO, FG, 고객사, 설비, IPC 데이터를 찾아 줍니다. 새 고객사, 새 브랜드, 개선 제안, 트라이얼 계량 결과는 대화로 입력할 수도 있습니다.',
        ],
        'steps' => [
            'id' => [
                'Klik tombol bulat di kanan bawah halaman.',
                'Ketik pertanyaan dengan bahasa sehari-hari, atau klik salah satu contoh.',
                'Sebutkan kode trial atau nama produk bila bertanya tentang data.',
                'Klik kode trial atau baris jawaban untuk membuka detailnya.',
                'Mau mengisi data? Tulis misalnya "tambah customer PT Maju", jawab pertanyaannya, lalu klik Simpan.',
                'Klik ikon Mulai percakapan baru untuk mengulang dari awal.',
            ],
            'en' => [
                'Click the round button at the bottom right of the page.',
                'Type your question in everyday words, or click an example.',
                'Mention the trial code or product name when you ask about data.',
                'Click a trial code or a row in the answer to see the details.',
                'Want to enter data? Write for example "add customer PT Maju", answer the questions, then click Save.',
                'Click the Start a new conversation icon to begin again.',
            ],
            'ko' => [
                '화면 오른쪽 아래의 둥근 버튼을 클릭합니다.',
                '평소 말투로 질문을 입력하거나 예시를 클릭합니다.',
                '데이터를 물을 때는 트라이얼 코드나 제품명을 함께 적습니다.',
                '답변의 트라이얼 코드나 행을 클릭하면 상세 내용이 열립니다.',
                '데이터를 입력하려면 "고객사 추가"처럼 적고 질문에 답한 뒤 저장을 클릭합니다.',
                '새 대화 시작 아이콘을 클릭하면 처음부터 다시 시작합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Asisten hanya menampilkan data yang boleh Anda lihat. Data yang Anda isi lewat chat baru tersimpan setelah Anda klik Simpan.', 'Jawaban AI bisa keliru. Untuk keputusan penting, periksa dokumennya.'],
            'en' => ['It only shows data you are allowed to see. What you enter by chat is saved only after you click Save.', 'AI answers can be wrong. Check the document before an important decision.'],
            'ko' => ['사용자에게 권한이 있는 데이터만 표시됩니다. 대화로 입력한 내용은 저장을 클릭해야 저장됩니다.', 'AI 답변은 틀릴 수 있으니 중요한 결정 전에는 문서를 확인해 주세요.'],
        ],
        'related' => ['rate_bot', 'my_work'],
    ],

    'rate_bot' => [
        'link' => null,
        'title' => ['id' => 'Menilai jawaban asisten', 'en' => 'Rate the assistant\'s answers', 'ko' => '어시스턴트 답변 평가'],
        'ask' => [
            'id' => ['Untuk apa tombol jempol di jawaban asisten?', 'jawaban chatbot salah', 'cara menilai jawaban asisten', 'chatbot belajar dari mana', 'asisten tidak mengerti pertanyaan saya'],
            'en' => ['What are the thumbs up and down for?', 'the chatbot gave a wrong answer', 'how does the chatbot learn'],
            'ko' => ['답변의 엄지 버튼은 무엇인가요?', '챗봇 답변이 틀렸어요'],
        ],
        'steps' => [
            'id' => [
                'Jawaban benar: klik jempol ke atas (Membantu).',
                'Jawaban salah: klik jempol ke bawah (Kurang membantu).',
                'Tidak dimengerti: tulis ulang lebih singkat dan sebutkan kode trial, nama produk, atau nama menunya.',
            ],
            'en' => [
                'Good answer: click thumbs up (Helpful).',
                'Wrong answer: click thumbs down (Not helpful).',
                'Not understood: ask again in fewer words and name the trial code, product or menu.',
            ],
            'ko' => [
                '맞는 답변: 엄지 위로(도움이 됨)를 클릭합니다.',
                '틀린 답변: 엄지 아래로(도움이 안 됨)를 클릭합니다.',
                '이해하지 못한 경우: 더 짧게 다시 쓰고 트라이얼 코드, 제품명, 메뉴 이름을 적습니다.',
            ],
        ],
        'notes' => [
            'id' => ['Asisten belajar setiap malam dari pertanyaan dan penilaian semua pengguna, jadi penilaian Anda sangat membantu.', 'Pertanyaan yang belum bisa dijawab dicatat agar Admin dapat mengajarkannya.'],
            'en' => ['The assistant learns every night from everybody\'s questions and ratings, so your rating really helps.', 'Questions it cannot answer yet are recorded so an Admin can teach it.'],
            'ko' => ['어시스턴트는 매일 밤 모든 사용자의 질문과 평가로 학습하므로 평가가 큰 도움이 됩니다.', '답하지 못한 질문은 기록되어 Admin이 가르칠 수 있습니다.'],
        ],
        'related' => ['use_bot'],
    ],
];
