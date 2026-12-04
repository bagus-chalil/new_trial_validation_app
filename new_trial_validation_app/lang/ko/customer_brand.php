<?php

return [
    'customer' => '고객사 (회사)',
    'brand' => '브랜드',
    'brand_hint' => '위 고객사의 브랜드입니다. 없으면 비워 두세요.',
    'no_brand' => '고객사 :customer 에 등록된 브랜드가 없습니다.',
    'add_brand' => '브랜드 추가',
    'add_brand_title' => ':customer 브랜드 추가',
    'brand_name' => '브랜드 이름',
    'save' => '저장',
    'cancel' => '취소',
    'ask_pie' => 'PIE에 브랜드 추가를 요청하세요.',
    'page' => [
        'title' => '고객사 & 브랜드',
        'description' => '고객사는 주문하는 회사이고 브랜드는 그 회사가 판매하는 상표입니다. 여기에서 관리하며 모든 양식에서 사용됩니다.',
        'add' => '고객사 추가',
        'edit' => '수정',
        'search' => '고객사, 코드 또는 브랜드 검색',
        'summary' => '고객사 {c}개 · 활성 브랜드 {b}개',
        'empty' => '고객사가 없습니다.',
        'all' => '전체',
        'deactivate' => '비활성화',
        'activate' => '활성화',
    ],
    'fields' => [
        'code' => '회사 코드',
        'name' => '고객사(회사) 이름',
        'customer_code' => 'iERP 코드',
        'category' => '분류',
        'brands' => '브랜드',
        'brands_hint' => '한 줄에 브랜드 하나, 또는 쉼표로 구분하세요. 목록에서 뺀 브랜드는 비활성화됩니다.',
        'active' => '활성',
        'inactive' => '비활성',
    ],
    'toast' => [
        'saved' => '고객사 :name 저장됨.',
    ],
];
