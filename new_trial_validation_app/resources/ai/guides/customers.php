<?php

// Source: CustomerBrandController, pages/master-data/customers.tsx, lang/*/customer_brand.php.
return [
    'add_customer' => [
        'link' => 'master-data.customers.index',
        'can' => 'add-customers',
        'title' => ['id' => 'Menambah customer', 'en' => 'Add a customer', 'ko' => '고객사 추가'],
        'ask' => [
            'id' => ['Bagaimana cara menambah customer?', 'cara menambahkan customer gmn', 'customer belum ada di daftar', 'input pelanggan baru', 'daftarkan klien baru'],
            'en' => ['How do I add a customer?', 'register a new client'],
            'ko' => ['고객사는 어떻게 추가하나요?'],
        ],
        'who' => ['id' => 'QA, PRNI, dan Admin.', 'en' => 'QA, PRNI and Admin.', 'ko' => 'QA, PRNI, Admin.'],
        'steps' => [
            'id' => [
                'Buka menu Master Data > Customer & Brand.',
                'Ketik nama customer di kotak pencarian lalu klik Cari, untuk memastikan customer belum terdaftar.',
                'Klik Tambah customer.',
                'Isi Kode perusahaan (contoh: KKI-ABC) dan Nama customer (perusahaan). Keduanya wajib.',
                'Bila ada, isi Kode iERP, Kategori, dan Brand (satu brand per baris).',
                'Klik Simpan.',
            ],
            'en' => [
                'Open Master Data > Customer & Brand.',
                'Type the customer name in the search box and search, to make sure it is not registered yet.',
                'Click Add customer.',
                'Fill in the company code (for example KKI-ABC) and the customer (company) name. Both are required.',
                'If you have them, fill in the iERP code, the category and the brands (one brand per line).',
                'Save.',
            ],
            'ko' => [
                '마스터 데이터 > 고객사 & 브랜드 메뉴를 엽니다.',
                '검색창에 고객사 이름을 입력해 이미 등록되어 있는지 확인합니다.',
                '고객사 추가 버튼을 클릭합니다.',
                '회사 코드(예: KKI-ABC)와 고객사 이름을 입력합니다. 둘 다 필수입니다.',
                '있으면 iERP 코드, 카테고리, 브랜드(한 줄에 하나)를 입력합니다.',
                '저장합니다.',
            ],
        ],
        'notes' => [
            'id' => ['Kode hanya huruf, angka, dan tanda hubung, maksimal 20 karakter. Nama customer tidak boleh sama dengan yang sudah ada.', 'Saat mengisi form yang memakai customer, Anda juga bisa menekan "Customer belum ada? Tambah customer" tanpa pindah halaman.'],
            'en' => ['The code takes letters, numbers and hyphens only, up to 20 characters. The customer name must not exist yet.', 'In forms that use a customer you can also add one there, without leaving the page.'],
            'ko' => ['코드는 영문, 숫자, 하이픈만 가능하며 최대 20자입니다. 고객사 이름은 중복될 수 없습니다.', '고객사를 사용하는 양식 안에서도 페이지를 떠나지 않고 추가할 수 있습니다.'],
        ],
        'related' => ['add_brand', 'edit_customer', 'customer_vs_brand'],
    ],
    'add_brand' => [
        'link' => 'master-data.customers.index',
        'can' => 'add-customers',
        'title' => ['id' => 'Menambah brand ke customer', 'en' => 'Add a brand to a customer', 'ko' => '고객사에 브랜드 추가'],
        'ask' => [
            'id' => ['Bagaimana cara menambah brand?', 'brand belum ada di daftar', 'cara input merek baru'],
            'en' => ['How do I add a brand?', 'add a new brand to a customer'],
            'ko' => ['브랜드는 어떻게 추가하나요?'],
        ],
        'who' => ['id' => 'QA, PRNI, dan Admin.', 'en' => 'QA, PRNI and Admin.', 'ko' => 'QA, PRNI, Admin.'],
        'steps' => [
            'id' => [
                'Di form yang memakai customer (misalnya Assessment atau Check Tooling), pilih customer-nya dulu.',
                'Di kolom Brand, klik Tambah brand.',
                'Isi Nama brand lalu klik Simpan. Brand langsung bisa dipilih.',
            ],
            'en' => [
                'In a form that uses a customer (for example Assessment or Check Tooling), pick the customer first.',
                'At the Brand field, choose to add a brand.',
                'Type the brand name and save. You can pick the brand right away.',
            ],
            'ko' => [
                '고객사를 사용하는 양식(예: Assessment, Check Tooling)에서 먼저 고객사를 선택합니다.',
                '브랜드 항목에서 브랜드 추가를 클릭합니다.',
                '브랜드 이름을 입력하고 저장하면 바로 선택할 수 있습니다.',
            ],
        ],
        'notes' => [
            'id' => ['QA dan Admin juga bisa menambah brand lewat Master Data > Customer & Brand > Ubah, satu brand per baris. Brand yang dihapus dari daftar itu menjadi nonaktif.'],
            'en' => ['QA and Admin can also edit the customer in Master Data > Customer & Brand, one brand per line. A brand removed from that list is switched off.'],
            'ko' => ['QA와 Admin은 마스터 데이터 > 고객사 & 브랜드에서 고객사를 수정해 한 줄에 하나씩 브랜드를 추가할 수도 있습니다. 목록에서 지운 브랜드는 비활성화됩니다.'],
        ],
        'related' => ['add_customer', 'edit_customer', 'customer_vs_brand'],
    ],
    'edit_customer' => [
        'link' => 'master-data.customers.index',
        'can' => 'manage-master-data',
        'title' => ['id' => 'Mengubah atau menonaktifkan customer', 'en' => 'Edit or deactivate a customer', 'ko' => '고객사 수정 및 비활성화'],
        'ask' => [
            'id' => ['Bagaimana cara mengubah data customer?', 'cara hapus customer', 'menonaktifkan customer', 'ganti nama customer', 'mengaktifkan kembali customer nonaktif'],
            'en' => ['How do I edit a customer?', 'deactivate a customer', 'delete a customer'],
            'ko' => ['고객사 정보는 어떻게 수정하나요?'],
        ],
        'who' => ['id' => 'QA dan Admin. PRNI hanya bisa menambah.', 'en' => 'QA and Admin. PRNI can only add.', 'ko' => 'QA, Admin. PRNI는 추가만 가능합니다.'],
        'steps' => [
            'id' => ['Buka menu Master Data > Customer & Brand dan cari customer-nya.', 'Klik Ubah untuk memperbaiki kode, nama, kategori, atau daftar brand, lalu klik Simpan.', 'Klik Nonaktifkan bila customer tidak dipakai lagi, atau Aktifkan untuk memakainya kembali.'],
            'en' => ['Open Master Data > Customer & Brand and find the customer.', 'Edit the row to correct the code, name, category or brands, then save.', 'Deactivate the customer when it is no longer used, or activate it to use it again.'],
            'ko' => ['마스터 데이터 > 고객사 & 브랜드 메뉴에서 고객사를 찾습니다.', '수정에서 코드, 이름, 카테고리, 브랜드를 고치고 저장합니다.', '더 이상 사용하지 않으면 비활성화하고, 다시 사용하려면 활성화합니다.'],
        ],
        'notes' => [
            'id' => ['Customer tidak dihapus, hanya dinonaktifkan, supaya riwayat data lama tetap utuh.'],
            'en' => ['Customers are never deleted, only switched off, so older records stay complete.'],
            'ko' => ['이전 기록을 유지하기 위해 고객사는 삭제되지 않고 비활성화만 됩니다.'],
        ],
        'related' => ['add_customer', 'add_brand'],
    ],
    'customer_vs_brand' => [
        'link' => 'master-data.customers.index',
        'title' => ['id' => 'Beda customer dan brand', 'en' => 'Customer versus brand', 'ko' => '고객사와 브랜드의 차이'],
        'ask' => [
            'id' => ['Apa bedanya customer dan brand?', 'perbedaan customer dengan merek', 'apa itu brand dan customer'],
            'en' => ['What is the difference between customer and brand?', 'customer versus brand'],
            'ko' => ['고객사와 브랜드는 무엇이 다른가요?'],
        ],
        'text' => [
            'id' => 'Customer adalah perusahaan yang memesan produk. Brand adalah merek yang dijual perusahaan itu. Satu customer bisa punya beberapa brand, karena itu pilih customer dulu, baru brand-nya.',
            'en' => 'A customer is the company that orders the product. A brand is what that company sells. One customer can have several brands, so pick the customer first and then the brand.',
            'ko' => '고객사는 제품을 주문하는 회사이고, 브랜드는 그 회사가 판매하는 상표입니다. 한 고객사에 여러 브랜드가 있을 수 있으므로 고객사를 먼저 선택한 뒤 브랜드를 선택합니다.',
        ],
        'related' => ['add_customer', 'add_brand'],
    ],
];
