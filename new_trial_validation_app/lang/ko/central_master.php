<?php

// 통합 FG / Bulk / 포장재 마스터 데이터 (Trial Validation v2.0 Tahap M).
return [
    'head_title' => 'FG, Bulk, PM 마스터',
    'title' => 'FG, Bulk, 포장재(PM) 마스터',
    'description' => 'FG, Bulk, PM 코드의 단일 기준 데이터입니다. IPC도 같은 데이터를 사용하며 IPC 제품 마스터 화면에서 이곳에 기록합니다.',
    'readonly_note' => '이 데이터는 조회만 가능합니다. PIE와 관리자만 수정할 수 있습니다.',

    'tabs' => ['fg' => '완제품(FG)', 'bulk' => 'Bulk', 'pm' => '포장재(PM)'],

    'filters' => [
        'search' => '코드 또는 이름 검색',
        'status' => '상태',
        'all' => '전체',
        'active' => '사용',
        'inactive' => '미사용',
        'unverified' => '미검증',
        'apply' => '적용',
    ],

    'columns' => [
        'fg_code' => 'FG 코드',
        'name' => '이름',
        'brand_customer' => '브랜드',
        'product_type' => '제품 유형',
        'bulks' => 'Bulk',
        'pms' => 'PM',
        'bom' => 'BOM',
        'status' => '상태',
        'source' => '출처',
        'action' => '작업',
        'bulk_code' => 'Bulk 코드',
        'fg_count' => '사용 FG 수',
        'pm_code' => 'PM 코드',
        'pm_type' => '구분',
        'supplier' => '공급업체',
        'uom' => '단위',
        'description' => '설명 / 규격',
    ],

    'status' => [
        'active' => '사용',
        'inactive' => '미사용',
        'verified' => 'iERP 검증됨',
        'unverified' => '미검증',
    ],

    'source' => ['manual' => '직접 입력', 'ipc_seed' => 'IPC 초기 데이터', 'ierp' => 'iERP', 'ipc_app' => 'IPC 앱'],
    'pm_types' => ['primary' => '1차', 'secondary' => '2차', 'tertiary' => '3차'],

    'actions' => [
        'add_fg' => 'FG 추가',
        'add_bulk' => 'Bulk 추가',
        'add_pm' => 'PM 추가',
        'edit' => '수정',
        'save' => '저장',
        'activate' => '사용 처리',
        'deactivate' => '미사용 처리',
    ],

    'form' => [
        'fg_title_create' => '완제품(FG) 추가',
        'fg_title_edit' => '완제품(FG) 수정',
        'bulk_title_create' => 'Bulk 추가',
        'bulk_title_edit' => 'Bulk 수정',
        'pm_title_create' => '포장재(PM) 추가',
        'pm_title_edit' => '포장재(PM) 수정',
        'bulk_codes' => 'Bulk 코드',
        'bulk_codes_hint' => '쉼표, 공백 또는 줄바꿈으로 구분하세요. 없는 코드는 자동으로 생성되며, 첫 번째 코드가 주 Bulk가 됩니다.',
        'pm_codes' => '포장재(PM)',
        'pm_placeholder' => 'PM 선택',
        'pm_search' => 'PM 검색',
        'pm_empty' => 'PM이 없습니다. 먼저 포장재(PM) 탭에서 추가하세요.',
        'bom' => 'BOM 요약',
        'bom_hint' => '첫 번째 벌크가 주 벌크입니다. iERP에서 BOM을 붙여 넣으면 마스터에 없는 벌크/PM 코드가 자동 생성되며, 행 입력에서는 포장재 탭에서 PM 코드를 선택합니다.',
        'bom_mode_paste' => 'iERP에서 붙여넣기',
        'bom_mode_rows' => '행 입력',
        'bom_paste_placeholder' => "iERP의 BOM을 여기에 붙여 넣으세요. 예:\n6729050033 MOL Moell ... Sunscreen\n6729050087S0 MOL Moell ... 30g #Master Box",
        'bom_paste_hint' => '벌크(10자리)와 PM(12자) 코드를 자동으로 읽으며, # 뒤의 텍스트는 PM 구성품이 됩니다.',
        'bom_paste_replace_hint' => '입력하면 이 FG의 BOM이 붙여 넣은 내용으로 교체됩니다. 현재 BOM을 유지하려면 비워 두세요.',
        'bom_kind' => '유형',
        'bom_bulk' => '벌크',
        'bom_pm' => 'PM',
        'bom_code' => '코드',
        'bom_bulk_placeholder' => '벌크 코드',
        'bom_add_bulk' => '벌크 추가',
        'bom_add_pm' => 'PM 추가',
        'bom_remove' => '행 삭제',
        'bom_empty' => '벌크 / PM이 없습니다.',
        'bom_more' => 'PM :count개 더',
        'code_locked' => '코드는 변경할 수 없습니다.',
        'unverified_hint' => '새 FG는 코드가 iERP 공식 목록과 일치할 때까지 미검증 상태입니다.',
        'none' => '미설정',
    ],

    'toast' => [
        'created' => ':code 추가되었습니다.',
        'saved' => ':code 저장되었습니다.',
    ],

    'validation' => [
        'dummy_fg' => '더미 FG 코드는 마스터에 등록할 수 없습니다.',
        'fg_exists' => '이미 존재하는 FG 코드입니다.',
        'bulk_exists' => '이미 존재하는 Bulk 코드입니다.',
        'pm_exists' => '이미 존재하는 PM 코드입니다.',
        'code_locked' => '수정 시 코드는 변경할 수 없습니다.',
    ],

    'empty' => '데이터가 없습니다.',
    'item_label' => '건',
    'add_from_assessment' => 'FG가 없나요? FG 마스터에서 추가하세요',
    'add_from_assessment_ask' => 'FG가 없나요? PIE / 관리자에게 FG 마스터 추가를 요청하세요.',
];
