<?php

// Source: ../ipc_app (routes/batches.php, FormRequests, IpcBatchPolicy, resources/js/pages) and ../portal.
// IPC is a separate app with Indonesian screens only: button names stay Indonesian in every language, link/can stay null.
return [
    'what_is_ipc' => [
        'title' => ['id' => 'Apa itu aplikasi IPC', 'en' => 'What the IPC app is', 'ko' => 'IPC 앱이란'],
        'ask' => [
            'id' => ['Apa itu IPC?', 'ipc itu aplikasi apa', 'kepanjangan ipc', 'hubungan ipc dengan trial validation', 'in process control itu apa'],
            'en' => ['What is IPC?', 'what does ipc stand for', 'how is ipc related to trial validation'],
            'ko' => ['IPC가 무엇인가요?'],
        ],
        'text' => [
            'id' => 'IPC (In Process Control) adalah aplikasi terpisah untuk pemeriksaan mutu saat produksi, per batch: Startup Check, Filling, Packing, Finished Good, lalu Approval dan cetak laporan. Aplikasi ini dibuka dari portal QAC dan memakai akun sendiri, berbeda dengan akun Trial Validation.',
            'en' => 'IPC (In Process Control) is a separate app for quality checks during production, per batch: Startup Check, Filling, Packing, Finished Good, then approval and the printed report. You open it from the QAC portal and it has its own account, different from your Trial Validation account.',
            'ko' => 'IPC(In Process Control)는 생산 중 배치별 품질 검사를 위한 별도의 앱입니다. Startup Check, Filling, Packing, Finished Good, 승인, 보고서 인쇄 순서로 진행됩니다. QAC 포털에서 열며, Trial Validation과는 다른 별도 계정을 사용합니다.',
        ],
        'notes' => [
            'id' => [
                'FG dan bulk berasal dari master pusat Trial Validation. Line berasal dari Master Mesin Trial Validation.',
                'IPC membaca IM yang berlaku dari IM master di Trial Validation untuk dicocokkan saat Startup Check.',
                'Batch IPC terlihat di Product Journey Trial Validation, tetapi hanya bisa diisi di aplikasi IPC.',
            ],
            'en' => [
                'FG and bulk come from the central master in Trial Validation. Lines come from its machine master.',
                'IPC reads the effective IM from the IM master in Trial Validation and compares it during Startup Check.',
                'IPC batches are visible in the Product Journey of Trial Validation, but can only be filled in inside the IPC app.',
            ],
            'ko' => [
                'FG와 벌크는 Trial Validation의 중앙 마스터에서, 라인은 설비 마스터에서 가져옵니다.',
                'IPC는 Trial Validation의 IM 마스터에서 유효한 IM을 읽어 Startup Check 때 비교합니다.',
                'IPC 배치는 Trial Validation의 Product Journey에서 볼 수 있지만, 작성은 IPC 앱에서만 가능합니다.',
            ],
        ],
        'related' => ['ipc_login', 'ipc_create_batch', 'what_is_journey'],
    ],
    'ipc_login' => [
        'title' => ['id' => 'Membuka dan masuk ke aplikasi IPC', 'en' => 'Open and sign in to the IPC app', 'ko' => 'IPC 앱 열기 및 로그인'],
        'ask' => [
            'id' => ['Bagaimana cara login ke IPC?', 'cara masuk aplikasi ipc', 'tidak bisa login ipc', 'lupa password ipc', 'ganti password ipc'],
            'en' => ['How do I log in to IPC?', 'forgot my ipc password', 'change ipc password'],
            'ko' => ['IPC 로그인은 어떻게 하나요?'],
        ],
        'steps' => [
            'id' => [
                'Buka portal QAC Super Apps, lalu pada kartu IPC klik Buka Aplikasi.',
                'Isi Email dan Password akun IPC Anda, lalu klik Masuk.',
                'Untuk mengganti password: di IPC buka Apps > Password, isi password saat ini dan password baru dua kali, lalu klik Simpan Password.',
            ],
            'en' => [
                'Open the QAC Super Apps portal and click Open Application on the IPC card.',
                'Enter the Email and Password of your IPC account, then click "Masuk".',
                'To change your password: in IPC open Apps > Password, enter the current password and the new one twice, then click "Simpan Password".',
            ],
            'ko' => [
                'QAC Super Apps 포털을 열고 IPC 카드에서 애플리케이션 열기를 클릭합니다.',
                'IPC 계정의 Email과 Password를 입력하고 "Masuk"을 클릭합니다.',
                '비밀번호 변경: IPC에서 Apps > Password를 열고 현재 비밀번호와 새 비밀번호(두 번)를 입력한 뒤 "Simpan Password"를 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => [
                'Akun IPC tidak sama dengan akun Trial Validation. Akun dibuat oleh Admin IPC di Apps > Manajemen User.',
                'Lupa password, atau akun sudah dinonaktifkan? Minta Admin IPC mengatur ulang password atau mengaktifkan akun Anda.',
            ],
            'en' => [
                'An IPC account is not the same as a Trial Validation account. The IPC Admin creates it in Apps > "Manajemen User".',
                'Forgot your password, or was your account switched off? Ask the IPC Admin to reset the password or activate the account.',
            ],
            'ko' => [
                'IPC 계정은 Trial Validation 계정과 다릅니다. IPC Admin이 Apps > "Manajemen User"에서 만듭니다.',
                '비밀번호를 잊었거나 계정이 비활성화된 경우 IPC Admin에게 재설정 또는 활성화를 요청하세요.',
            ],
        ],
        'related' => ['ipc_roles', 'ipc_install_certificate', 'what_is_ipc'],
    ],
    'ipc_roles' => [
        'title' => ['id' => 'Peran pengguna di aplikasi IPC', 'en' => 'User roles in the IPC app', 'ko' => 'IPC 앱의 사용자 역할'],
        'ask' => [
            'id' => ['Apa saja role di IPC?', 'hak akses ipc', 'siapa yang boleh isi ipc', 'tombol batch baru tidak ada di ipc', 'tambah user ipc'],
            'en' => ['What roles are there in IPC?', 'who has access rights in ipc', 'add an ipc user'],
            'ko' => ['IPC에는 어떤 역할이 있나요?', 'IPC 권한'],
        ],
        'text' => [
            'id' => 'Hak di aplikasi IPC mengikuti role akun Anda: Staff (QC) membuat batch dan mengisi semua pemeriksaan, juga batch yang dimulai shift lain. Approver Level 1 (QC Verifikator) dan Approver Level 2 (Team Leader, Part Leader, Supervisor) memberi keputusan. Admin bisa semuanya, termasuk master data, user, arsip, dan hapus.',
            'en' => 'What you can do in the IPC app depends on the role of your account. Staff (QC) create batches and fill in all checks, also for batches started by another shift. Approver Level 1 (QC verifier) and Approver Level 2 (Team Leader, Part Leader, Supervisor) decide. Admin can do everything, including master data, users, archive and delete.',
            'ko' => 'IPC 앱의 권한은 계정 역할에 따라 다릅니다. Staff(QC)는 배치를 만들고 모든 검사를 작성하며, 다른 교대조가 시작한 배치도 작성할 수 있습니다. Approver Level 1(QC 검증자)과 Level 2(Team Leader, Part Leader, Supervisor)는 승인 여부를 결정합니다. Admin은 마스터 데이터, 사용자, 보관, 삭제를 포함해 모두 가능합니다.',
        ],
        'notes' => [
            'id' => [
                'Approver hanya melihat batch yang sudah sampai tahap Approval, dan tidak bisa membuat atau mengisi batch.',
                'Admin menambah user di Apps > Manajemen User > Tambah User: Nama, Email, Password, dan Role.',
            ],
            'en' => [
                'Approvers only see batches that have reached the Approval stage, and cannot create or fill in batches.',
                'Admin adds users in Apps > "Manajemen User" > "Tambah User": name, email, password and role.',
            ],
            'ko' => [
                'Approver는 Approval 단계에 도달한 배치만 볼 수 있으며, 배치를 만들거나 작성할 수 없습니다.',
                'Admin은 Apps > "Manajemen User" > "Tambah User"에서 이름, 이메일, 비밀번호, 역할을 입력해 사용자를 추가합니다.',
            ],
        ],
        'related' => ['ipc_login', 'ipc_approval', 'ipc_create_batch'],
    ],
    'ipc_create_batch' => [
        'title' => ['id' => 'Membuat batch baru di aplikasi IPC', 'en' => 'Create a new batch in the IPC app', 'ko' => 'IPC 앱에서 새 배치 만들기'],
        'ask' => [
            'id' => ['Bagaimana cara membuat batch IPC?', 'cara input batch baru di ipc', 'format no batch ipc', 'scan label bulk ipc', 'tidak bisa buat batch ipc'],
            'en' => ['How do I create an IPC batch?', 'ipc batch number format'],
            'ko' => ['IPC 배치는 어떻게 만드나요?'],
        ],
        'who' => ['id' => 'Staff (QC) dan Admin IPC.', 'en' => 'IPC Staff (QC) and Admin.', 'ko' => 'IPC Staff(QC)와 Admin.'],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka Batch, lalu klik Batch Baru.',
                'Bila ada label bulk, pakai Scan Label Bulk > Ambil foto label supaya sebagian isian dibantu AI. Periksa hasilnya.',
                'Pilih FG Code. Nama produk terisi otomatis dan semua Bulk Code tercentang; sisakan minimal satu.',
                'Isi No Batch FG, contoh 26Y034/JLB, dan Shelf Life (bulan atau tahun).',
                'Pilih Tipe Alur: Fillpack + FG, Filling saja, atau Packing + FG.',
                'Klik Buat Batch & Lanjut ke Startup Check.',
            ],
            'en' => [
                'In the IPC app open Batch and click "Batch Baru".',
                'If you have the bulk label, use "Scan Label Bulk" > "Ambil foto label" so the AI helps to fill in some fields. Check the result.',
                'Choose the FG Code. The product name is filled in and all Bulk Codes are ticked; keep at least one.',
                'Fill in "No Batch FG", for example 26Y034/JLB, and "Shelf Life" (months or years).',
                'Choose "Tipe Alur" (flow): "Fillpack + FG", "Filling saja" (filling only) or "Packing + FG".',
                'Click "Buat Batch & Lanjut ke Startup Check".',
            ],
            'ko' => [
                'IPC 앱에서 Batch를 열고 "Batch Baru"를 클릭합니다.',
                '벌크 라벨이 있으면 "Scan Label Bulk" > "Ambil foto label"로 AI가 일부 항목을 채우게 할 수 있습니다. 결과를 확인하세요.',
                'FG Code를 선택합니다. 제품명이 자동 입력되고 모든 Bulk Code가 선택됩니다. 최소 하나는 남겨 두세요.',
                '"No Batch FG"(예: 26Y034/JLB)와 "Shelf Life"(월 또는 년)를 입력합니다.',
                '"Tipe Alur"(흐름)를 선택합니다: "Fillpack + FG", "Filling saja"(충진만), "Packing + FG".',
                '"Buat Batch & Lanjut ke Startup Check"를 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => [
                'Line dipilih nanti di Startup Check. FG, No Batch, dan alur tidak bisa diubah setelah batch dibuat.',
                'Muncul "Produk ini belum punya bulk code aktif"? Minta Admin IPC menambahkannya di Master Produk.',
            ],
            'en' => [
                'The line is chosen later, in Startup Check. FG, batch number and flow cannot be changed after the batch is made.',
                'If you see "Produk ini belum punya bulk code aktif", the product has no active bulk code: ask the IPC Admin to add it in "Master Produk".',
            ],
            'ko' => [
                '라인은 나중에 Startup Check에서 선택합니다. 배치를 만든 뒤에는 FG, 배치 번호, 흐름을 바꿀 수 없습니다.',
                '"Produk ini belum punya bulk code aktif"가 나오면 활성 벌크 코드가 없는 것입니다. IPC Admin에게 "Master Produk"에 추가를 요청하세요.',
            ],
        ],
        'related' => ['ipc_flow_types', 'ipc_startup_check', 'ipc_wrong_batch'],
    ],
    'ipc_flow_types' => [
        'title' => ['id' => 'Tipe alur dan tahap batch di aplikasi IPC', 'en' => 'Flow types and batch stages in the IPC app', 'ko' => 'IPC 앱의 흐름 유형과 배치 단계'],
        'ask' => [
            'id' => ['Apa beda fillpack dan filling saja di IPC?', 'tipe alur ipc', 'tahapan ipc apa saja', 'urutan proses ipc'],
            'en' => ['What are the IPC flow types?', 'ipc stages in order'],
            'ko' => ['IPC 흐름 유형은 무엇이 있나요?', 'IPC 단계 순서'],
        ],
        'text' => [
            'id' => 'Tipe alur dipilih saat membuat batch di aplikasi IPC dan menentukan tahap yang harus diisi:',
            'en' => 'The flow is chosen when the batch is created in the IPC app. It decides which stages must be filled in:',
            'ko' => '흐름은 IPC 앱에서 배치를 만들 때 선택하며, 작성해야 할 단계를 결정합니다.',
        ],
        'notes' => [
            'id' => [
                'Fillpack + FG: Startup Check, Filling, Packing, Finished Good, Approval, Selesai.',
                'Filling saja: Startup Check, Filling, Approval, Selesai.',
                'Packing + FG: Startup Check, Packing, Finished Good, Approval, Selesai.',
                'Pada Fillpack, Packing bisa dimulai setelah Filling punya satu simpanan, dan Finished Good setelah Packing punya satu simpanan.',
                'Untuk melanjutkan batch: buka Batch, pilih batch-nya, lalu klik tombol Buka pada tahap yang sedang berjalan.',
            ],
            'en' => [
                'Fillpack + FG: Startup Check, Filling, Packing, Finished Good, Approval, done ("Selesai").',
                '"Filling saja" (filling only): Startup Check, Filling, Approval, done.',
                'Packing + FG: Startup Check, Packing, Finished Good, Approval, done.',
                'In Fillpack, Packing can start once Filling has one save, and Finished Good once Packing has one save.',
                'To continue a batch: open Batch, choose the batch, then click the "Buka" button of the stage in progress.',
            ],
            'ko' => [
                'Fillpack + FG: Startup Check, Filling, Packing, Finished Good, Approval, 완료("Selesai").',
                '"Filling saja"(충진만): Startup Check, Filling, Approval, 완료.',
                'Packing + FG: Startup Check, Packing, Finished Good, Approval, 완료.',
                'Fillpack에서는 Filling이 한 번 저장되면 Packing을, Packing이 한 번 저장되면 Finished Good을 시작할 수 있습니다.',
                '배치 이어서 작성: Batch에서 배치를 선택하고 진행 중인 단계의 "Buka" 버튼을 클릭합니다.',
            ],
        ],
        'related' => ['ipc_create_batch', 'ipc_progress_vs_finish', 'ipc_approval'],
    ],
    'ipc_startup_check' => [
        'title' => ['id' => 'Mengisi Startup Check di aplikasi IPC', 'en' => 'Fill in Startup Check in the IPC app', 'ko' => 'IPC 앱에서 Startup Check 작성'],
        'ask' => [
            'id' => ['Bagaimana cara mengisi startup check?', 'startup check tidak bisa disimpan', 'yang wajib di startup check', 'exp date startup check tidak bisa diketik', 'pilih line di startup check'],
            'en' => ['How do I fill in the startup check?', 'cannot save startup check'],
            'ko' => ['Startup Check는 어떻게 작성하나요?'],
        ],
        'who' => ['id' => 'Staff (QC) dan Admin IPC.', 'en' => 'IPC Staff (QC) and Admin.', 'ko' => 'IPC Staff(QC)와 Admin.'],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka batch, lalu buka Startup Check.',
                'Pilih Line, isi Mixing Date dan Shelf Life. Exp Date dihitung otomatis.',
                'Isi Nomor IM, Validation Report, Pemeriksaan Produk, dan Jenis Kemasan Primer.',
                'Isi semua item checklist.',
                'Ambil foto Label Bulk (wajib). Isi format coding dan foto Actual Coding tiap kemasan, atau pilih N/A.',
                'Klik Simpan & Lanjut.',
            ],
            'en' => [
                'In the IPC app open the batch, then Startup Check.',
                'Choose the Line, fill in "Mixing Date" and "Shelf Life". "Exp Date" is calculated.',
                'Fill in "Nomor IM", "Validation Report", "Pemeriksaan Produk" and "Jenis Kemasan Primer".',
                'Answer every checklist item.',
                'Take the "Label Bulk" photo (required). Fill in the coding format and "Actual Coding" photo of each packaging level, or choose N/A.',
                'Click "Simpan & Lanjut".',
            ],
            'ko' => [
                'IPC 앱에서 배치를 열고 Startup Check를 엽니다.',
                'Line을 선택하고 "Mixing Date"와 "Shelf Life"를 입력합니다. "Exp Date"는 자동 계산됩니다.',
                '"Nomor IM", "Validation Report", "Pemeriksaan Produk", "Jenis Kemasan Primer"를 입력합니다.',
                '체크리스트의 모든 항목에 답합니다.',
                '"Label Bulk" 사진(필수)을 찍습니다. 포장 단계별 코딩 형식과 "Actual Coding" 사진을 입력하거나 N/A를 선택합니다.',
                '"Simpan & Lanjut"를 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => [
                'Tidak bisa disimpan? Isian wajib yang kosong ditandai merah. Belum ada simpan sementara, jadi jangan tutup halaman sebelum disimpan (foto langsung tersimpan).',
                'Isi Filling Range Min/Max bila ada, karena dipakai di Filling Check.',
                'Setelah disimpan, form terkunci. Koreksi hanya lewat Minta Revisi dari approver.',
            ],
            'en' => [
                'Cannot save? Empty required fields turn red. There is no draft, so do not close the page before saving (photos are stored at once).',
                'Fill in "Filling Range" Min/Max if you have it; Filling Check uses it.',
                'After saving the form is locked. It can only be corrected when the approver asks for a revision.',
            ],
            'ko' => [
                '저장되지 않으면 비어 있는 필수 항목이 빨간색으로 표시됩니다. 임시 저장이 없으므로 저장 전에 페이지를 닫지 마세요(사진은 바로 저장됨).',
                '"Filling Range" Min/Max가 있으면 입력하세요. Filling Check에서 사용됩니다.',
                '저장 후에는 잠기며, 승인자가 수정을 요청할 때만 고칠 수 있습니다.',
            ],
        ],
        'related' => ['ipc_im_number', 'ipc_startup_ai', 'ipc_start_inspection'],
    ],
    'ipc_im_number' => [
        'title' => ['id' => 'Nomor IM di Startup Check aplikasi IPC', 'en' => 'The IM number in Startup Check of the IPC app', 'ko' => 'IPC 앱 Startup Check의 IM 번호'],
        'ask' => [
            'id' => ['Kenapa nomor IM tidak ditemukan di IPC?', 'nomor im di startup check', 'kartu im master qa di ipc', 'im berubah di tengah batch ipc', 'hasil pass fail review im ipc'],
            'en' => ['Why is the IM number not found in IPC?', 'im changed during an ipc batch'],
            'ko' => ['IPC에서 IM 번호를 찾을 수 없는 이유는 무엇인가요?'],
        ],
        'text' => [
            'id' => 'Nomor IM wajib diisi di Startup Check aplikasi IPC. Kartu IM master QA mencocokkannya dengan IM yang berlaku di Trial Validation. Kartu ini hanya memberi tahu dan tidak menghalangi penyimpanan.',
            'en' => 'The IM number ("Nomor IM") is required in Startup Check of the IPC app. The "IM master QA" card compares it with the effective IM in Trial Validation. The card only informs you; it never blocks saving.',
            'ko' => 'IPC 앱의 Startup Check에서 IM 번호("Nomor IM")는 필수입니다. "IM master QA" 카드가 Trial Validation의 유효한 IM과 비교합니다. 안내용이며 저장을 막지 않습니다.',
        ],
        'notes' => [
            'id' => [
                'Tidak ditemukan atau belum berlaku: periksa ketikan dengan lembar IM, lalu tanyakan ke QA. IM dibuat dan dirilis di Trial Validation, bukan di IPC.',
                'Revisi lama: ada revisi IM yang lebih baru. Pastikan lembar IM di line adalah revisi terbaru.',
                'IM yang berlaku saat Startup Check disematkan ke batch. Berat filling dan EXP lalu dinilai PASS, FAIL, atau REVIEW.',
                'Bila IM berubah di tengah batch, Approver Level 1 atau Admin memilih tetap memakai revisi lama atau pindah, dengan alasan.',
            ],
            'en' => [
                'Not found or not effective yet: compare your typing with the IM sheet, then ask QA. An IM is made and released in Trial Validation, not in IPC.',
                'Old revision: a newer IM revision exists. Make sure the sheet at the line is the latest one.',
                'The IM that is effective at Startup Check is pinned to the batch. Filling weight and EXP are then rated PASS, FAIL or REVIEW.',
                'If the IM changes during the batch, Approver Level 1 or Admin chooses to keep the old revision or switch, with a reason.',
            ],
            'ko' => [
                '찾을 수 없거나 아직 유효하지 않은 경우: IM 문서와 입력값을 비교한 뒤 QA에 문의하세요. IM은 IPC가 아닌 Trial Validation에서 작성 및 배포됩니다.',
                '이전 개정: 더 새로운 IM 개정이 있습니다. 라인의 문서가 최신인지 확인하세요.',
                'Startup Check 시점의 유효한 IM이 배치에 고정되고, 충진 중량과 EXP가 PASS, FAIL, REVIEW로 평가됩니다.',
                '배치 도중 IM이 바뀌면 Approver Level 1 또는 Admin이 사유를 적고 기존 개정 유지 또는 변경을 선택합니다.',
            ],
        ],
        'related' => ['ipc_startup_check', 'create_im', 'ipc_startup_ai'],
    ],
    'ipc_startup_ai' => [
        'title' => ['id' => 'Rekomendasi AI (baca foto) di aplikasi IPC', 'en' => 'AI photo reading in the IPC app', 'ko' => 'IPC 앱의 AI 사진 판독'],
        'ask' => [
            'id' => ['Bagaimana cara pakai baca AI di IPC?', 'rekomendasi ai ipc', 'hasil ai ipc salah baca', 'ai ipc minta foto ulang', 'nomor im terisi dari ai ipc'],
            'en' => ['How does the AI reading in IPC work?', 'ipc ai result is wrong'],
            'ko' => ['IPC의 AI 판독은 어떻게 사용하나요?'],
        ],
        'steps' => [
            'id' => [
                'Di Startup Check aplikasi IPC, ambil foto Label Bulk, IM Number, dan coding primer. AI membacanya di latar belakang.',
                'Lihat kartu Rekomendasi AI: Sesuai, Beda, atau Cek manual.',
                'Bandingkan dengan foto. Bila saran isi benar, klik tombol Pakai.',
                'Bila salah baca, klik "Hasil belum pas? Beri masukan ke AI", jelaskan letak tulisannya, lalu klik Baca ulang dengan masukan ini.',
                'Bila muncul "Saran: ambil ulang foto ini", foto ulang dengan tulisan yang jelas dan terang.',
            ],
            'en' => [
                'In Startup Check of the IPC app, take the Label Bulk, IM Number and primary coding photos. The AI reads them in the background.',
                'Look at the "Rekomendasi AI" card: "Sesuai" (match), "Beda" (different) or "Cek manual" (check yourself).',
                'Compare with the photo. If the suggested value is right, click the "Pakai" button.',
                'If it read wrongly, click "Hasil belum pas? Beri masukan ke AI", describe where the text is, then click "Baca ulang dengan masukan ini".',
                'If you see "Saran: ambil ulang foto ini", take the photo again with clear, bright text.',
            ],
            'ko' => [
                'IPC 앱의 Startup Check에서 Label Bulk, IM Number, 1차 코딩 사진을 찍으면 AI가 백그라운드에서 읽습니다.',
                '"Rekomendasi AI" 카드를 확인합니다: "Sesuai"(일치), "Beda"(다름), "Cek manual"(직접 확인).',
                '사진과 비교해 제안 값이 맞으면 "Pakai" 버튼을 클릭합니다.',
                '잘못 읽었으면 "Hasil belum pas? Beri masukan ke AI"를 클릭하고 글자 위치를 설명한 뒤 "Baca ulang dengan masukan ini"를 클릭합니다.',
                '"Saran: ambil ulang foto ini"가 나오면 글자가 선명하고 밝게 다시 찍습니다.',
            ],
        ],
        'notes' => [
            'id' => ['Hasil AI hanya saran dan tidak menghalangi penyimpanan. Anda tetap harus memeriksa.', 'Kartu ini hanya muncul bila fitur AI diaktifkan di server IPC.'],
            'en' => ['The AI result is only advice and never blocks saving. You still have to check it.', 'The card only appears when the AI feature is switched on for the IPC server.'],
            'ko' => ['AI 결과는 참고용이며 저장을 막지 않습니다. 반드시 직접 확인하세요.', '이 카드는 IPC 서버에서 AI 기능이 켜져 있을 때만 표시됩니다.'],
        ],
        'related' => ['ipc_startup_check', 'ipc_im_number', 'ipc_camera_problem'],
    ],
    'ipc_start_inspection' => [
        'title' => ['id' => 'Mengisi Start Inspection di aplikasi IPC', 'en' => 'Fill in Start Inspection in the IPC app', 'ko' => 'IPC 앱에서 Start Inspection 작성'],
        'ask' => [
            'id' => ['Bagaimana cara mengisi start inspection?', 'start inspection ipc di mana', '30 sampel berat start inspection', 'weight master box ipc'],
            'en' => ['How do I fill in the start inspection?', 'where is start inspection in ipc'],
            'ko' => ['Start Inspection은 어떻게 작성하나요?'],
        ],
        'who' => ['id' => 'Staff (QC) dan Admin IPC.', 'en' => 'IPC Staff (QC) and Admin.', 'ko' => 'IPC Staff(QC)와 Admin.'],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka Startup Check pada batch, lalu klik kartu Start Inspection.',
                'Isi semua item: OK, Partial OK, atau Not OK. N/A hanya ada pada beberapa item.',
                'Isi Volume / Weight untuk 30 sampel, semuanya wajib. Bagian ini tidak ada pada alur Packing + FG.',
                'Isi Weight Master Box bila sudah ada (gram, bilangan bulat).',
                'Klik Simpan.',
            ],
            'en' => [
                'In the IPC app open Startup Check of the batch and click the "Start Inspection" card.',
                'Answer every item: OK, Partial OK or Not OK. Only some items have N/A.',
                'Fill in "Volume / Weight" for all 30 samples; they are required. This part does not exist in the Packing + FG flow.',
                'Fill in "Weight Master Box" if you already have it (whole grams).',
                'Click "Simpan".',
            ],
            'ko' => [
                'IPC 앱에서 배치의 Startup Check를 열고 "Start Inspection" 카드를 클릭합니다.',
                '모든 항목에 OK, Partial OK, Not OK 중 하나를 선택합니다. N/A는 일부 항목에만 있습니다.',
                '"Volume / Weight" 30개 샘플을 모두 입력합니다(필수). Packing + FG 흐름에는 없습니다.',
                '이미 있으면 "Weight Master Box"를 입력합니다(그램, 정수).',
                '"Simpan"을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Start Inspection disimpan terpisah dari Startup Check dan terkunci setelah disimpan.', 'Weight Master Box yang belum terisi masih bisa diisi satu kali di Packing Check, selama Packing belum selesai.'],
            'en' => ['Start Inspection is saved separately from Startup Check and is locked after saving.', 'An empty "Weight Master Box" can still be filled in once in Packing Check, as long as Packing is not finished.'],
            'ko' => ['Start Inspection은 Startup Check와 따로 저장되며, 저장 후 잠깁니다.', '비워 둔 "Weight Master Box"는 Packing이 끝나기 전까지 Packing Check에서 한 번 입력할 수 있습니다.'],
        ],
        'related' => ['ipc_startup_check', 'ipc_filling_check', 'ipc_packing_check'],
    ],
    'ipc_filling_check' => [
        'title' => ['id' => 'Mengisi Filling Check di aplikasi IPC', 'en' => 'Fill in Filling Check in the IPC app', 'ko' => 'IPC 앱에서 Filling Check 작성'],
        'ask' => [
            'id' => ['Bagaimana cara mengisi filling check?', 'filling check tidak bisa diselesaikan', 'berat di luar filling range', 'filling check belum terbuka'],
            'en' => ['How do I fill in the filling check?', 'weight outside the filling range'],
            'ko' => ['Filling Check는 어떻게 작성하나요?'],
        ],
        'who' => ['id' => 'Staff (QC) dan Admin IPC.', 'en' => 'IPC Staff (QC) and Admin.', 'ko' => 'IPC Staff(QC)와 Admin.'],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka batch, lalu buka Filling Check (terbuka setelah Startup Check disimpan).',
                'Isi Sample Bulk & Odor dan Sample Leakage Test.',
                'Isi berat sampel. Untuk menyimpan progress cukup minimal satu berat.',
                'Klik Simpan Progress untuk setiap putaran pemeriksaan.',
                'Pada putaran terakhir isi 10 berat, Decision, dan Remarks, lalu klik Selesaikan.',
            ],
            'en' => [
                'In the IPC app open the batch, then Filling Check (it opens after Startup Check is saved).',
                'Fill in "Sample Bulk & Odor" and "Sample Leakage Test".',
                'Fill in the sample weights. One weight is enough to save progress.',
                'Click "Simpan Progress" for each round of checks.',
                'In the last round fill in all 10 weights, "Decision" and "Remarks", then click "Selesaikan".',
            ],
            'ko' => [
                'IPC 앱에서 배치를 열고 Filling Check를 엽니다(Startup Check 저장 후 열림).',
                '"Sample Bulk & Odor"와 "Sample Leakage Test"를 입력합니다.',
                '샘플 중량을 입력합니다. 진행 저장은 중량 하나만 있어도 됩니다.',
                '검사 회차마다 "Simpan Progress"를 클릭합니다.',
                '마지막 회차에 중량 10개, "Decision", "Remarks"를 모두 입력하고 "Selesaikan"을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Berat di luar Filling Range tetap bisa disimpan, tetapi Remarks wajib diisi.', 'Setelah Selesaikan, Filling Check terkunci.', 'Alur Packing + FG tidak memiliki Filling Check.'],
            'en' => ['A weight outside the Filling Range can still be saved, but Remarks are then required.', 'After "Selesaikan" the Filling Check is locked.', 'The Packing + FG flow has no Filling Check.'],
            'ko' => ['Filling Range를 벗어난 중량도 저장할 수 있지만 Remarks가 필수입니다.', '"Selesaikan" 후 Filling Check는 잠깁니다.', 'Packing + FG 흐름에는 Filling Check가 없습니다.'],
        ],
        'related' => ['ipc_progress_vs_finish', 'ipc_packing_check', 'ipc_revision'],
    ],
    'ipc_packing_check' => [
        'title' => ['id' => 'Mengisi Packing Check di aplikasi IPC', 'en' => 'Fill in Packing Check in the IPC app', 'ko' => 'IPC 앱에서 Packing Check 작성'],
        'ask' => [
            'id' => ['Bagaimana cara mengisi packing check?', 'packing check tidak bisa diselesaikan', 'foto wajib packing check', 'std bruto mb packing check'],
            'en' => ['How do I fill in the packing check?', 'cannot finish packing check'],
            'ko' => ['Packing Check는 어떻게 작성하나요?'],
        ],
        'who' => ['id' => 'Staff (QC) dan Admin IPC.', 'en' => 'IPC Staff (QC) and Admin.', 'ko' => 'IPC Staff(QC)와 Admin.'],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka batch, lalu buka Packing Check. Periksa line packing-nya.',
                'Isi 17 item checklist (Conform, Not Conform, atau N/A) dan Weight of MB. Ini wajib di setiap simpanan.',
                'Isi Std Bruto MB, Line Leader, Machines Coding, dan Data Timbang. Keempatnya terkunci setelah pertama kali disimpan, jadi periksa dulu.',
                'Klik Simpan Progress untuk setiap putaran.',
                'Pada putaran terakhir ambil 5 foto, isi Decision dan Remarks, lalu klik Selesaikan.',
            ],
            'en' => [
                'In the IPC app open the batch, then Packing Check. Check the packing line.',
                'Fill in the 17 checklist items (Conform, Not Conform or N/A) and "Weight of MB". They are required on every save.',
                'Fill in "Std Bruto MB", "Line Leader", "Machines Coding" and "Data Timbang". These four lock after they are first saved, so check them.',
                'Click "Simpan Progress" for each round.',
                'In the last round take the 5 photos, fill in "Decision" and "Remarks", then click "Selesaikan".',
            ],
            'ko' => [
                'IPC 앱에서 배치를 열고 Packing Check를 엽니다. 포장 라인을 확인합니다.',
                '체크리스트 17개 항목(Conform, Not Conform, N/A)과 "Weight of MB"를 입력합니다. 저장할 때마다 필수입니다.',
                '"Std Bruto MB", "Line Leader", "Machines Coding", "Data Timbang"을 입력합니다. 처음 저장하면 잠기므로 먼저 확인하세요.',
                '회차마다 "Simpan Progress"를 클릭합니다.',
                '마지막 회차에 사진 5장을 찍고 "Decision"과 "Remarks"를 입력한 뒤 "Selesaikan"을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Foto: Palletisasi, Color, Primary Coding, Secondary Coding, dan Tersier Coding / Shipper.', 'Pada alur Fillpack, Packing baru bisa diselesaikan setelah Filling Check selesai.'],
            'en' => ['Photos: palletisation, colour, primary coding, secondary coding and tertiary coding / shipper.', 'In the Fillpack flow, Packing can only be finished after Filling Check is finished.'],
            'ko' => ['사진: 팔레트 적재, 색상, 1차 코딩, 2차 코딩, 3차 코딩 / 외박스.', 'Fillpack 흐름에서는 Filling Check가 끝나야 Packing을 완료할 수 있습니다.'],
        ],
        'related' => ['ipc_finished_check', 'ipc_progress_vs_finish', 'ipc_filling_check'],
    ],
    'ipc_finished_check' => [
        'title' => ['id' => 'Mengisi Finished Good Check di aplikasi IPC', 'en' => 'Fill in the Finished Good check in the IPC app', 'ko' => 'IPC 앱에서 Finished Good 검사 작성'],
        'ask' => [
            'id' => ['Bagaimana cara mengisi finished good check?', 'finished check tidak bisa diselesaikan', 'sampling aql ipc', 'format no pallet qty ipc'],
            'en' => ['How do I fill in the finished good check?', 'aql sampling in ipc'],
            'ko' => ['Finished Good Check는 어떻게 작성하나요?'],
        ],
        'who' => ['id' => 'Staff (QC) dan Admin IPC.', 'en' => 'IPC Staff (QC) and Admin.', 'ko' => 'IPC Staff(QC)와 Admin.'],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka batch, lalu buka Finished Good (terbuka setelah Packing punya satu simpanan).',
                'Isi Quantity WI (pcs). Jumlah sampling AQL terisi otomatis.',
                'Isi Masterbox, contoh 4,17,55,78, dan No. Pallet & Qty, contoh 1/2016.',
                'Isi temuan cacat pada tabel. Baris tanpa temuan boleh kosong.',
                'Klik Simpan Progress bila pemeriksaan belum selesai.',
                'Bila selesai: ambil foto WI Number, Exp Date, dan Color, isi Disposition dan Remarks, lalu klik Selesaikan.',
            ],
            'en' => [
                'In the IPC app open the batch, then Finished Good (it opens once Packing has one save).',
                'Fill in "Quantity WI" (pcs). The AQL sampling numbers are filled in for you.',
                'Fill in "Masterbox", for example 4,17,55,78, and "No. Pallet & Qty", for example 1/2016.',
                'Enter the defects in the table. Rows without findings may stay empty.',
                'Click "Simpan Progress" if you are not done yet.',
                'When done: take the WI Number, Exp Date and Color photos, fill in "Disposition" and "Remarks", then click "Selesaikan".',
            ],
            'ko' => [
                'IPC 앱에서 배치를 열고 Finished Good을 엽니다(Packing이 한 번 저장되면 열림).',
                '"Quantity WI"(pcs)를 입력하면 AQL 샘플 수량이 자동 입력됩니다.',
                '"Masterbox"(예: 4,17,55,78)와 "No. Pallet & Qty"(예: 1/2016)를 입력합니다.',
                '표에 불량 내용을 입력합니다. 없는 행은 비워 두어도 됩니다.',
                '아직 끝나지 않았으면 "Simpan Progress"를 클릭합니다.',
                '끝나면 WI Number, Exp Date, Color 사진을 찍고 "Disposition"과 "Remarks"를 입력한 뒤 "Selesaikan"을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Selesaikan baru bisa setelah Packing Check selesai. Setelah itu batch masuk ke Approval.', 'Foto Exp Date tidak bisa diganti setelah simpanan pertama. Foto WI Number (maksimal 4) tetap bisa ditambah.'],
            'en' => ['You can only finish after Packing Check is finished. The batch then goes to Approval.', 'The Exp Date photo cannot be replaced after the first save. WI Number photos (up to 4) can still be added.'],
            'ko' => ['Packing Check가 끝나야 완료할 수 있으며, 이후 배치는 Approval로 넘어갑니다.', 'Exp Date 사진은 첫 저장 후 바꿀 수 없습니다. WI Number 사진(최대 4장)은 계속 추가할 수 있습니다.'],
        ],
        'related' => ['ipc_approval', 'ipc_progress_vs_finish', 'ipc_packing_check'],
    ],
    'ipc_progress_vs_finish' => [
        'title' => ['id' => 'Simpan Progress dan Selesaikan di aplikasi IPC', 'en' => '"Simpan Progress" and "Selesaikan" in the IPC app', 'ko' => 'IPC 앱의 "Simpan Progress"와 "Selesaikan"'],
        'ask' => [
            'id' => ['Apa beda simpan progress dan selesaikan di IPC?', 'apa itu th progress ipc', 'maksimal simpan progress ipc', 'form ipc kosong lagi setelah simpan progress'],
            'en' => ['What is the difference between Simpan Progress and Selesaikan in IPC?', 'what is TH progress in ipc'],
            'ko' => ['IPC의 Simpan Progress와 Selesaikan은 무엇이 다른가요?'],
        ],
        'text' => [
            'id' => 'Di aplikasi IPC, Simpan Progress mencatat satu putaran pemeriksaan (TH Progress) dan tahap tetap terbuka. Selesaikan menutup dan mengunci tahap itu. Keduanya ada di Filling, Packing, dan Finished Good.',
            'en' => 'In the IPC app, "Simpan Progress" records one round of checks (TH Progress) and keeps the stage open. "Selesaikan" finishes and locks the stage. Both exist in Filling, Packing and Finished Good.',
            'ko' => 'IPC 앱에서 "Simpan Progress"는 검사 한 회차(TH Progress)를 기록하고 단계를 열어 둡니다. "Selesaikan"은 단계를 완료하고 잠급니다. Filling, Packing, Finished Good에 모두 있습니다.',
        ],
        'notes' => [
            'id' => [
                'Maksimal 10 putaran per tahap. Putaran ke-10 harus memakai Selesaikan.',
                'Isian Filling kosong lagi setelah Simpan Progress karena siap untuk putaran berikutnya. Data sebelumnya ada di Riwayat Simpan.',
                'Saat menekan Selesaikan, Anda bisa memakai salah satu riwayat simpan atau isi form saat ini.',
            ],
            'en' => [
                'Up to 10 rounds per stage. Round 10 must be saved with "Selesaikan".',
                'The Filling form is empty again after "Simpan Progress" because it is ready for the next round. Earlier data is in "Riwayat Simpan".',
                'When you click "Selesaikan" you can use one of the saved rounds or what is in the form now.',
            ],
            'ko' => [
                '단계마다 최대 10회차이며, 10회차는 "Selesaikan"으로 저장해야 합니다.',
                '"Simpan Progress" 후 Filling 양식이 비는 것은 다음 회차를 위한 것입니다. 이전 데이터는 "Riwayat Simpan"에 있습니다.',
                '"Selesaikan"을 클릭하면 저장된 회차 또는 현재 양식 내용 중에서 선택할 수 있습니다.',
            ],
        ],
        'related' => ['ipc_filling_check', 'ipc_packing_check', 'ipc_revision'],
    ],
    'ipc_approval' => [
        'title' => ['id' => 'Menyetujui atau menolak batch di aplikasi IPC', 'en' => 'Approve or reject a batch in the IPC app', 'ko' => 'IPC 앱에서 배치 승인 또는 반려'],
        'ask' => [
            'id' => ['Bagaimana cara approve batch IPC?', 'approval ipc level 1 level 2', 'cara reject batch ipc', 'approval ipc belum selesai', 'siapa yang approve ipc'],
            'en' => ['How do I approve an IPC batch?', 'reject an ipc batch'],
            'ko' => ['IPC 배치는 어떻게 승인하나요?'],
        ],
        'who' => [
            'id' => 'Approver Level 1 (QC Verifikator), Approver Level 2 (Team Leader, Part Leader, Supervisor), dan Admin.',
            'en' => 'Approver Level 1 (QC verifier), Approver Level 2 (Team Leader, Part Leader, Supervisor) and Admin.',
            'ko' => 'Approver Level 1(QC 검증자), Approver Level 2(Team Leader, Part Leader, Supervisor), Admin.',
        ],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka menu Approval, lalu klik Tinjau pada batch.',
                'Klik Lihat Detail pada kartu laporan dan baca isinya.',
                'Pilih keputusan: Approved, Minta Revisi (hanya Level 1), atau Rejected.',
                'Isi Catatan. Wajib untuk Minta Revisi dan Rejected.',
                'Klik Simpan Keputusan Level 1 atau Simpan Keputusan Level 2.',
            ],
            'en' => [
                'In the IPC app open the Approval menu and click "Tinjau" on the batch.',
                'Click "Lihat Detail" on the report card and read it.',
                'Choose: Approved, "Minta Revisi" (ask for a revision, Level 1 only) or Rejected.',
                'Fill in "Catatan" (note). It is required for a revision and for Rejected.',
                'Click "Simpan Keputusan Level 1" or "Simpan Keputusan Level 2".',
            ],
            'ko' => [
                'IPC 앱에서 Approval 메뉴를 열고 배치의 "Tinjau"를 클릭합니다.',
                '보고서 카드의 "Lihat Detail"을 클릭해 내용을 확인합니다.',
                'Approved, "Minta Revisi"(수정 요청, Level 1만), Rejected 중에서 선택합니다.',
                '"Catatan"(메모)을 입력합니다. 수정 요청과 Rejected에는 필수입니다.',
                '"Simpan Keputusan Level 1" 또는 "Simpan Keputusan Level 2"를 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => [
                'Level 2 baru bisa memutuskan setelah Level 1 Approved, dan harus orang yang berbeda.',
                'Batch menjadi Selesai setelah semua kartu laporannya disetujui kedua level.',
                'Bila Level 2 menolak, laporan kembali ke Level 1. Batch yang Rejected tetap di Approval.',
            ],
            'en' => [
                'Level 2 can only decide after Level 1 approved, and must be a different person.',
                'The batch becomes "Selesai" (done) once both levels approved all its report cards.',
                'If Level 2 rejects, the report goes back to Level 1. A rejected batch stays in Approval.',
            ],
            'ko' => [
                'Level 2는 Level 1이 승인한 뒤에만 결정할 수 있으며 서로 다른 사람이어야 합니다.',
                '두 레벨이 모든 보고서 카드를 승인하면 배치가 "Selesai"(완료)가 됩니다.',
                'Level 2가 반려하면 보고서는 Level 1로 돌아갑니다. 반려된 배치는 Approval에 남습니다.',
            ],
        ],
        'related' => ['ipc_revision', 'ipc_print_report', 'ipc_roles'],
    ],
    'ipc_revision' => [
        'title' => ['id' => 'Memperbaiki isian yang sudah terkunci di aplikasi IPC', 'en' => 'Correct locked data in the IPC app', 'ko' => 'IPC 앱에서 잠긴 데이터 수정'],
        'ask' => [
            'id' => ['Bagaimana cara revisi data IPC?', 'salah isi ipc sudah terkunci', 'minta revisi ipc', 'koreksi ipc setelah selesaikan', 'banner revisi diminta di ipc'],
            'en' => ['How do I correct locked IPC data?', 'revision requested in ipc'],
            'ko' => ['IPC에서 잠긴 데이터는 어떻게 수정하나요?'],
        ],
        'who' => ['id' => 'Approver Level 1 atau Admin meminta revisi. Staff (QC) memperbaiki.', 'en' => 'Approver Level 1 or Admin asks for the revision. Staff (QC) make the correction.', 'ko' => 'Approver Level 1 또는 Admin이 수정을 요청하고 Staff(QC)가 수정합니다.'],
        'steps' => [
            'id' => [
                'QC: beri tahu Approver Level 1 bagian mana yang salah. Batch harus sudah di tahap Approval.',
                'Approver Level 1: di aplikasi IPC buka Approval > Tinjau > Lihat Detail, lalu pilih Minta Revisi.',
                'Pilih Bagian yang direvisi, isi Catatan, lalu klik Simpan Keputusan Level 1.',
                'QC: buka batch itu. Banner "Revisi diminta" menampilkan tombol Koreksi.',
                'Perbaiki datanya, isi Alasan koreksi, lalu simpan. Bila tahapnya terbuka lagi, klik Selesaikan.',
            ],
            'en' => [
                'QC: tell Approver Level 1 what is wrong. The batch must already be in the Approval stage.',
                'Approver Level 1: in the IPC app open Approval > "Tinjau" > "Lihat Detail" and choose "Minta Revisi".',
                'Choose "Bagian yang direvisi" (the part to correct), fill in "Catatan" and click "Simpan Keputusan Level 1".',
                'QC: open the batch. The "Revisi diminta" banner shows the "Koreksi" buttons.',
                'Correct the data, fill in "Alasan koreksi" (the reason) and save. If the stage is open again, click "Selesaikan".',
            ],
            'ko' => [
                'QC: 잘못된 부분을 Approver Level 1에게 알립니다. 배치가 Approval 단계에 있어야 합니다.',
                'Approver Level 1: IPC 앱에서 Approval > "Tinjau" > "Lihat Detail"을 열고 "Minta Revisi"를 선택합니다.',
                '"Bagian yang direvisi"(수정할 부분)를 선택하고 "Catatan"을 입력한 뒤 "Simpan Keputusan Level 1"을 클릭합니다.',
                'QC: 배치를 엽니다. "Revisi diminta" 배너에 "Koreksi" 버튼이 표시됩니다.',
                '데이터를 고치고 "Alasan koreksi"(사유)를 입력해 저장합니다. 단계가 다시 열려 있으면 "Selesaikan"을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Setelah semua tahap selesai lagi, laporan kembali ke antrean Approval dengan sendirinya.', 'FG, No Batch, dan tipe alur tidak bisa direvisi.'],
            'en' => ['Once all stages are finished again, the report returns to the Approval queue by itself.', 'FG, batch number and flow type cannot be revised.'],
            'ko' => ['모든 단계가 다시 완료되면 보고서는 자동으로 Approval 대기열로 돌아갑니다.', 'FG, 배치 번호, 흐름 유형은 수정할 수 없습니다.'],
        ],
        'related' => ['ipc_approval', 'ipc_wrong_batch', 'ipc_progress_vs_finish'],
    ],
    'ipc_print_report' => [
        'title' => ['id' => 'Mencetak laporan atau PDF di aplikasi IPC', 'en' => 'Print a report or PDF in the IPC app', 'ko' => 'IPC 앱에서 보고서 / PDF 인쇄'],
        'ask' => [
            'id' => ['Bagaimana cara cetak laporan IPC?', 'download pdf ipc', 'tombol cetak ipc tidak ada', 'print ulang laporan ipc'],
            'en' => ['How do I print the IPC report?', 'ipc pdf report'],
            'ko' => ['IPC 보고서는 어떻게 인쇄하나요?'],
        ],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka Batch, lalu pilih batch yang sudah Selesai.',
                'Di bagian Sudah selesai, klik Cetak Laporan.',
                'Pada laporan gabungan, klik Preview untuk melihat dulu atau Cetak untuk membuka PDF. Pada laporan lain, klik Lihat Detail, lalu Cetak.',
            ],
            'en' => [
                'In the IPC app open Batch and choose a batch that is "Selesai" (done).',
                'Under "Sudah selesai", click "Cetak Laporan".',
                'On the combined report, click "Preview" to look first or "Cetak" to open the PDF. On the other reports, click "Lihat Detail", then "Cetak".',
            ],
            'ko' => [
                'IPC 앱에서 Batch를 열고 "Selesai"(완료) 상태의 배치를 선택합니다.',
                '"Sudah selesai" 아래의 "Cetak Laporan"을 클릭합니다.',
                '통합 보고서는 "Preview"로 먼저 보거나 "Cetak"으로 PDF를 엽니다. 다른 보고서는 "Lihat Detail"을 클릭한 뒤 "Cetak"을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => [
                'Tombol cetak belum ada? Laporan baru bisa dicetak setelah semua Approval Level 1 dan Level 2 selesai.',
                'Selain Startup Check, laporannya mengikuti alur: Filling; Packing & FG (Gabungan); atau Filling & Packing (Gabungan) untuk Fillpack, sudah termasuk Finished Good.',
                'Setiap Cetak dicatat (siapa dan kapan), dan boleh dicetak ulang. Preview tidak dicatat.',
            ],
            'en' => [
                'No print button yet? The report can only be printed after all Level 1 and Level 2 approvals are done.',
                'Besides Startup Check, the report follows the flow: Filling; "Packing & FG (Gabungan)"; or "Filling & Packing (Gabungan)" for Fillpack, which includes Finished Good.',
                'Every "Cetak" is recorded (who and when) and you may print again. "Preview" is not recorded.',
            ],
            'ko' => [
                '인쇄 버튼이 없나요? Level 1과 Level 2 승인이 모두 끝나야 인쇄할 수 있습니다.',
                'Startup Check 외 보고서는 흐름에 따라 다릅니다: Filling, "Packing & FG (Gabungan)", Fillpack은 Finished Good이 포함된 "Filling & Packing (Gabungan)".',
                '"Cetak"은 사용자와 시간이 기록되며 재인쇄할 수 있습니다. "Preview"는 기록되지 않습니다.',
            ],
        ],
        'related' => ['ipc_approval', 'ipc_flow_types', 'ipc_wrong_batch'],
    ],
    'ipc_wrong_batch' => [
        'title' => ['id' => 'Batch salah, hapus, dan arsip di aplikasi IPC', 'en' => 'Wrong batch, delete and archive in the IPC app', 'ko' => 'IPC 앱의 잘못된 배치, 삭제, 보관'],
        'ask' => [
            'id' => ['Bagaimana cara hapus batch IPC?', 'salah no batch ipc', 'edit fg batch ipc', 'arsip batch ipc', 'kembalikan batch ipc dari tempat sampah'],
            'en' => ['How do I delete an IPC batch?', 'archive an ipc batch', 'wrong batch number in ipc'],
            'ko' => ['IPC 배치는 어떻게 삭제하나요?', 'IPC 배치 보관'],
        ],
        'who' => ['id' => 'Hanya Admin IPC.', 'en' => 'IPC Admin only.', 'ko' => 'IPC Admin만 가능합니다.'],
        'steps' => [
            'id' => [
                'FG, No Batch, dan tipe alur tidak bisa diedit. Bila salah, buat batch baru yang benar dan minta Admin menghapus yang salah.',
                'Admin: di aplikasi IPC buka Batch, lalu klik menu titik tiga pada kartu batch.',
                'Pilih Hapus, atau Pindahkan ke Arsip untuk batch yang sudah Selesai.',
                'Untuk memulihkan batch yang dihapus: buka Apps > Tempat Sampah, lalu klik Kembalikan.',
            ],
            'en' => [
                'FG, batch number and flow type cannot be edited. If they are wrong, create a correct batch and ask the Admin to delete the wrong one.',
                'Admin: in the IPC app open Batch and click the three-dot menu on the batch card.',
                'Choose "Hapus" (delete), or "Pindahkan ke Arsip" (archive) for a batch that is "Selesai" (done).',
                'To restore a deleted batch: open Apps > "Tempat Sampah" and click "Kembalikan".',
            ],
            'ko' => [
                'FG, 배치 번호, 흐름 유형은 수정할 수 없습니다. 잘못된 경우 올바른 배치를 새로 만들고 Admin에게 잘못된 배치의 삭제를 요청하세요.',
                'Admin: IPC 앱에서 Batch를 열고 배치 카드의 점 세 개 메뉴를 클릭합니다.',
                '"Hapus"(삭제)를 선택하거나, "Selesai"(완료) 배치는 "Pindahkan ke Arsip"(보관)을 선택합니다.',
                '삭제한 배치 복원: Apps > "Tempat Sampah"를 열고 "Kembalikan"을 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Batch yang diarsipkan ada di menu Arsip dan bisa dikembalikan lewat Keluarkan dari Arsip.'],
            'en' => ['Archived batches are in the "Arsip" menu and can be taken out with "Keluarkan dari Arsip".'],
            'ko' => ['보관된 배치는 "Arsip" 메뉴에 있으며 "Keluarkan dari Arsip"으로 되돌릴 수 있습니다.'],
        ],
        'related' => ['ipc_create_batch', 'ipc_revision', 'ipc_print_report'],
    ],
    'ipc_micro_result' => [
        'title' => ['id' => 'Hasil mikro di aplikasi IPC', 'en' => 'Micro results in the IPC app', 'ko' => 'IPC 앱의 미생물 결과'],
        'ask' => [
            'id' => ['Di mana input hasil mikro IPC?', 'micro check ipc tidak ada', 'menu mikrobiologi ipc'],
            'en' => ['Where do I enter micro results in IPC?', 'ipc micro check is missing'],
            'ko' => ['IPC에서 미생물 결과는 어디에 입력하나요?'],
        ],
        'text' => [
            'id' => 'Hasil mikro tidak dicatat di aplikasi IPC. Tahap Micro Check dan role Microbiologist sudah dihapus. Setelah Finished Good diselesaikan, batch langsung masuk ke Approval.',
            'en' => 'Micro results are not recorded in the IPC app. The Micro Check stage and the Microbiologist role were removed. After Finished Good is finished, the batch goes straight to Approval.',
            'ko' => '미생물 결과는 IPC 앱에 기록하지 않습니다. Micro Check 단계와 Microbiologist 역할은 삭제되었습니다. Finished Good이 완료되면 배치는 바로 Approval로 넘어갑니다.',
        ],
        'related' => ['ipc_finished_check', 'ipc_flow_types', 'ipc_approval'],
    ],
    'ipc_product_master' => [
        'title' => ['id' => 'Master Produk di aplikasi IPC', 'en' => 'The product master in the IPC app', 'ko' => 'IPC 앱의 제품 마스터'],
        'ask' => [
            'id' => ['Kenapa FG tidak muncul di IPC?', 'tambah produk di ipc', 'master produk ipc', 'tambah bulk code di ipc', 'ubah shelf life produk ipc'],
            'en' => ['Why does an FG not appear in IPC?', 'add a product in ipc'],
            'ko' => ['IPC에 FG가 보이지 않는 이유는 무엇인가요?', 'IPC 제품 추가'],
        ],
        'who' => ['id' => 'Hanya Admin IPC.', 'en' => 'IPC Admin only.', 'ko' => 'IPC Admin만 가능합니다.'],
        'steps' => [
            'id' => [
                'Di aplikasi IPC buka Apps > Master Produk dan cari FG code-nya.',
                'Belum ada? Klik Sinkronkan sekarang untuk mengambil data terbaru dari Trial Validation.',
                'Masih belum ada? Klik Produk Baru dan isi datanya.',
                'Untuk bulk code, klik "bulk code · Kelola" pada produknya.',
            ],
            'en' => [
                'In the IPC app open Apps > "Master Produk" and search for the FG code.',
                'Not there? Click "Sinkronkan sekarang" to get the latest data from Trial Validation.',
                'Still not there? Click "Produk Baru" and fill in the data.',
                'For bulk codes, click "bulk code · Kelola" on the product.',
            ],
            'ko' => [
                'IPC 앱에서 Apps > "Master Produk"을 열고 FG 코드를 검색합니다.',
                '없으면 "Sinkronkan sekarang"을 클릭해 Trial Validation의 최신 데이터를 가져옵니다.',
                '그래도 없으면 "Produk Baru"를 클릭해 입력합니다.',
                '벌크 코드는 제품의 "bulk code · Kelola"를 클릭합니다.',
            ],
        ],
        'notes' => [
            'id' => [
                'Kode FG, nama, status, dan bulk code disimpan di master pusat, jadi perubahan juga tampil di Trial Validation. Kode FG tidak bisa diubah.',
                'Shelf Life dan Formula Coding hanya milik IPC.',
                'Sinkron berjalan otomatis setiap 10 menit. Hanya FG aktif yang memang dipakai (bukan WIP) yang masuk ke IPC.',
            ],
            'en' => [
                'FG code, name, status and bulk codes are kept in the central master, so changes also show in Trial Validation. The FG code cannot be changed.',
                '"Shelf Life" and "Formula Coding" belong to IPC only.',
                'The sync runs every 10 minutes. Only active FGs that are really used (not WIP) come into IPC.',
            ],
            'ko' => [
                'FG 코드, 이름, 상태, 벌크 코드는 중앙 마스터에 저장되어 Trial Validation에도 반영됩니다. FG 코드는 변경할 수 없습니다.',
                '"Shelf Life"와 "Formula Coding"은 IPC 전용입니다.',
                '10분마다 자동 동기화됩니다. 실제 사용하는 활성 FG(WIP 제외)만 IPC로 들어옵니다.',
            ],
        ],
        'related' => ['add_fg', 'ipc_line_master', 'ipc_create_batch'],
    ],
    'ipc_line_master' => [
        'title' => ['id' => 'Master Line dan Test Type di aplikasi IPC', 'en' => 'Lines and test types in the IPC app', 'ko' => 'IPC 앱의 라인과 Test Type'],
        'ask' => [
            'id' => ['Kenapa line tidak muncul di IPC?', 'tambah line di ipc', 'master line ipc tidak bisa diedit', 'tambah test type ipc'],
            'en' => ['Why does a line not appear in IPC?', 'add a test type in ipc'],
            'ko' => ['IPC에 라인이 보이지 않는 이유는 무엇인가요?'],
        ],
        'who' => ['id' => 'Admin IPC. Data line dikelola di Trial Validation.', 'en' => 'IPC Admin. Line data is maintained in Trial Validation.', 'ko' => 'IPC Admin. 라인 데이터는 Trial Validation에서 관리합니다.'],
        'steps' => [
            'id' => [
                'Line tidak bisa ditambah atau diedit di aplikasi IPC. Buka Master Line & Mesin di Trial Validation.',
                'Pada line tersebut, isi "Dipakai di IPC sebagai" (Filling, Fillpack, atau Packing), lalu simpan.',
                'Di IPC buka Apps > Master Line, lalu klik Sinkronkan sekarang. Tanpa ini, line masuk otomatis setiap jam.',
                'Untuk test type: di IPC buka Apps > Master Test Type > Test Type Baru, isi nama dan kategori, lalu simpan.',
            ],
            'en' => [
                'Lines cannot be added or edited in the IPC app. Open Line & Machine Master in Trial Validation.',
                'On that line, fill in "Used in IPC as" (Filling, Fillpack or Packing) and save.',
                'In IPC open Apps > "Master Line" and click "Sinkronkan sekarang". Otherwise the line arrives by itself every hour.',
                'For a test type: in IPC open Apps > "Master Test Type" > "Test Type Baru", fill in the name and category, then save.',
            ],
            'ko' => [
                '라인은 IPC 앱에서 추가하거나 수정할 수 없습니다. Trial Validation의 라인·설비 마스터를 엽니다.',
                '해당 라인에서 "IPC 사용 구분"(Filling, Fillpack, Packing)을 설정하고 저장합니다.',
                'IPC에서 Apps > "Master Line"을 열고 "Sinkronkan sekarang"을 클릭합니다. 그렇지 않으면 매시간 자동 반영됩니다.',
                'Test Type: IPC에서 Apps > "Master Test Type" > "Test Type Baru"를 열고 이름과 카테고리를 입력해 저장합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Hanya line aktif yang tampil di Startup Check.'],
            'en' => ['Only active lines are shown in Startup Check.'],
            'ko' => ['활성 라인만 Startup Check에 표시됩니다.'],
        ],
        'related' => ['ipc_product_master', 'ipc_startup_check', 'what_is_ipc'],
    ],
    'ipc_camera_problem' => [
        'title' => ['id' => 'Kamera atau foto bermasalah di aplikasi IPC', 'en' => 'Camera or photo problems in the IPC app', 'ko' => 'IPC 앱의 카메라 / 사진 문제'],
        'ask' => [
            'id' => ['Kenapa kamera IPC tidak bisa dibuka?', 'foto ipc gagal diunggah', 'upload foto ipc dari galeri', 'izin kamera ipc', 'foto ipc buram'],
            'en' => ['Why does the IPC camera not open?', 'ipc photo upload fails'],
            'ko' => ['IPC 카메라가 열리지 않는 이유는 무엇인가요?'],
        ],
        'steps' => [
            'id' => [
                'Di aplikasi IPC, bila muncul "Tidak bisa mengakses kamera", izinkan kamera untuk halaman ini di browser, lalu klik Coba Lagi.',
                'Bila browser menulis "Tidak aman", pasang dulu sertifikat QAC dari portal. Tanpa itu kamera tidak bisa dipakai.',
                'Pilih kamera lain di pilihan Kamera bila gambarnya salah. Bila buram, pakai Fokus ulang.',
                'Bila muncul "Foto gagal diproses", ubah Kualitas foto ke Standar, lalu foto lagi.',
                'Bila unggahan lambat, periksa jaringan dan jangan tutup halaman sampai selesai.',
            ],
            'en' => [
                'In the IPC app, if you see "Tidak bisa mengakses kamera", allow the camera for this page in the browser, then click "Coba Lagi".',
                'If the browser says "Not secure", first install the QAC certificate from the portal. The camera does not work without it.',
                'Choose another camera under "Kamera" if the picture is wrong. If it is blurred, use "Fokus ulang".',
                'If you see "Foto gagal diproses", set "Kualitas foto" to "Standar" and take the photo again.',
                'If the upload is slow, check the network and do not close the page until it is done.',
            ],
            'ko' => [
                'IPC 앱에서 "Tidak bisa mengakses kamera"가 나오면 브라우저에서 이 페이지의 카메라를 허용하고 "Coba Lagi"를 클릭합니다.',
                '브라우저에 "주의 요함"이 표시되면 먼저 포털에서 QAC 인증서를 설치하세요. 없으면 카메라를 사용할 수 없습니다.',
                '화면이 잘못되면 "Kamera"에서 다른 카메라를 선택합니다. 흐리면 "Fokus ulang"을 사용합니다.',
                '"Foto gagal diproses"가 나오면 "Kualitas foto"를 "Standar"로 바꾸고 다시 찍습니다.',
                '업로드가 느리면 네트워크를 확인하고 끝날 때까지 페이지를 닫지 마세요.',
            ],
        ],
        'notes' => [
            'id' => ['Foto pemeriksaan hanya bisa diambil langsung dari kamera, tidak dari galeri.', 'Masih bermasalah? Laporkan lewat Apps > Lapor Kendala.'],
            'en' => ['Inspection photos can only be taken with the camera, not chosen from the gallery.', 'Still a problem? Report it in Apps > "Lapor Kendala".'],
            'ko' => ['검사 사진은 카메라로만 찍을 수 있으며 갤러리에서 선택할 수 없습니다.', '계속 문제가 있으면 Apps > "Lapor Kendala"로 신고하세요.'],
        ],
        'related' => ['ipc_install_certificate', 'ipc_startup_ai', 'ipc_startup_check'],
    ],
    'ipc_install_certificate' => [
        'title' => ['id' => 'Sertifikat dan instal portal untuk aplikasi IPC', 'en' => 'Certificate and portal install for the IPC app', 'ko' => 'IPC 앱용 인증서와 포털 설치'],
        'ask' => [
            'id' => ['Bagaimana cara pasang sertifikat untuk IPC?', 'ipc tidak aman di browser', 'instal aplikasi ipc di tablet', 'pasang ipc di hp', 'sertifikat qac ipc'],
            'en' => ['How do I install the certificate for IPC?', 'ipc says not secure', 'install ipc on a tablet'],
            'ko' => ['IPC 인증서는 어떻게 설치하나요?'],
        ],
        'steps' => [
            'id' => [
                'Buka portal QAC (aplikasi IPC dibuka dari sini), lalu klik "Muncul peringatan Tidak aman? Pasang sertifikat QAC" di bagian bawah.',
                'Pilih tab perangkat Anda: Windows, Android, atau iPad / iPhone.',
                'Windows: klik Unduh Pemasangan Otomatis, buka berkasnya, klik Yes, lalu tutup semua jendela Chrome / Edge.',
                'Android dan iPad: klik Unduh Sertifikat, lalu ikuti langkah di halaman itu sampai selesai.',
                'Buka lagi portal dan klik Instal Aplikasi. Di iPad pakai Safari: Share > Add to Home Screen.',
            ],
            'en' => [
                'Open the QAC portal (the IPC app is opened from here) and click the link about the "Not secure" warning at the bottom.',
                'Choose the tab of your device: Windows, Android, or iPad / iPhone.',
                'Windows: click Download Automatic Setup, open the file, click Yes, then close all Chrome / Edge windows.',
                'Android and iPad: click Download Certificate and follow all steps on that page.',
                'Open the portal again and click Install Application. On an iPad use Safari: Share > Add to Home Screen.',
            ],
            'ko' => [
                'QAC 포털(IPC 앱을 여는 곳)을 열고 아래쪽의 "주의 요함" 경고 안내 링크를 클릭합니다.',
                '기기 탭을 선택합니다: Windows, Android, iPad / iPhone.',
                'Windows: 자동 설치 파일 다운로드를 클릭해 파일을 실행하고 예(Yes)를 클릭한 뒤 Chrome / Edge 창을 모두 닫습니다.',
                'Android와 iPad: 인증서 다운로드를 클릭하고 페이지의 절차를 끝까지 따릅니다.',
                '포털을 다시 열고 앱 설치를 클릭합니다. iPad는 Safari에서 공유 > 홈 화면에 추가를 사용합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Cukup satu kali per perangkat. Yang terpasang adalah portalnya; IPC dibuka dari portal itu.', 'Di iPad, jangan lupa mengaktifkan sertifikat di Certificate Trust Settings.'],
            'en' => ['Once per device is enough. What you install is the portal; IPC is opened from it.', 'On an iPad, do not forget to switch the certificate on in Certificate Trust Settings.'],
            'ko' => ['기기당 한 번이면 됩니다. 설치되는 것은 포털이며, IPC는 포털에서 엽니다.', 'iPad에서는 인증서 신뢰 설정(Certificate Trust Settings)에서 인증서를 꼭 켜세요.'],
        ],
        'related' => ['ipc_camera_problem', 'ipc_login', 'what_is_ipc'],
    ],
];
