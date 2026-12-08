<?php

// Trial lists (per-status + tracking), the shared trials table, and the
// Need Review / Need Approval queues.
return [
    'legacy_badge' => '기존 데이터',
    'table' => [
        'trial_code' => '트라이얼 코드',
        'product_name' => '제품명',
        'finish_good_code' => '완제품 코드',
        'product_type' => '포장 유형',
        'validation_scope' => '트라이얼 유형',
        'status' => '상태',
        'progress' => '진행 상황',
        'created_at' => '작성일',
        'pending_with' => '대기 담당자',
        'actions' => '작업',
        'edit' => '수정',
        'delete' => '삭제',
        'delete_title' => '이 드래프트 트라이얼을 삭제하시겠습니까?',
        'delete_description' => ':code 트라이얼이 휴지통으로 이동됩니다. 관리자가 휴지통 메뉴에서 복원할 수 있습니다.',
        'delete_pending' => '삭제 대기',
        'delete_req' => '삭제 요청',
        'delete_req_title' => '이 트라이얼의 삭제를 요청할까요?',
        'delete_req_desc' => ':code 은(는) 이미 초안을 벗어났으므로 관리자의 승인이 필요합니다.',
        'delete_reason' => '사유 (필수)',
        'delete_approve' => '삭제 승인',
        'delete_reject' => '삭제 거절',
        'delete_ap_title' => '이 트라이얼 삭제를 승인할까요?',
        'delete_ap_desc' => ':code 이(가) 휴지통으로 이동됩니다. 관리자는 휴지통 메뉴에서 복원할 수 있습니다.',
        'delete_rj_title' => '삭제 요청을 거절할까요?',
        'delete_rj_desc' => ':code 은(는) 그대로 유지됩니다.',
        'archive' => '보관함으로 이동',
        'archive_title' => '이 트라이얼을 보관함으로 이동하시겠습니까?',
        'archive_description' => ':code 트라이얼이 일반 트라이얼 목록에서 숨겨집니다. 데이터는 그대로 유지되며 나중에 복원할 수 있습니다.',
        'empty' => '선택한 조건에 해당하는 트라이얼이 없습니다.',
        'item_label' => '트라이얼',
    ],

    'list' => [
        'new_trial' => '신규 트라이얼',
        'search_placeholder' => '트라이얼 코드, 제품, 완제품 코드, 트라이얼 유형, 설비',
        'empty' => '이 페이지에 트라이얼이 없습니다.',
        'filters' => [
            'search' => '검색',
            'status' => '상태',
            'product_type' => '포장 유형',
            'validation_scope' => '트라이얼 유형',
            'all_validation_scopes' => '전체 트라이얼 유형',
            'date_from' => '시작일',
            'date_to' => '종료일',
            'chip_from' => '시작',
            'chip_to' => '종료',
        ],
        'groups' => [
            'approved' => [
                'title' => '승인 완료 트라이얼',
                'subtitle' => '승인이 완료된 트라이얼 목록입니다.',
            ],
            'tracking' => [
                'title' => '진행 현황',
                'subtitle' => '진행 중인 모든 트라이얼(검토 중 및 승인 대기)을 확인합니다. 이 페이지는 조회 전용이며, 검토 및 승인 작업은 검토 대기 및 승인 대기 메뉴에서 수행하십시오.',
            ],
            'need_revision' => [
                'title' => '수정 필요 트라이얼',
                'subtitle' => '수정을 위해 담당자(Staff)에게 반송된 트라이얼입니다.',
            ],
            'rejected' => [
                'title' => '반려 트라이얼',
                'subtitle' => '최종 반려된 트라이얼입니다.',
            ],
            'draft' => [
                'title' => '작성 중 트라이얼',
                'subtitle' => '아직 작성 중인 트라이얼입니다.',
            ],
        ],
    ],

    'queue' => [
        'search_placeholder' => '트라이얼 코드 또는 제품 검색',
        'trial' => '트라이얼',
        'product' => '제품',
        'product_type' => '포장 유형',
        'status' => '상태',
    ],

    'reviews' => [
        'title' => '검토 대기',
        'description' => '소속 부서의 검토가 필요한 트라이얼입니다. 관련된 모든 부서는 이 페이지에서 검토를 진행할 수 있습니다.',
        'round' => '차수',
        'reviewer' => '검토자',
        'comment' => '의견',
        'action' => '확인 및 검토',
        'empty' => '대기 중인 검토가 없습니다.',
        'item_label' => '검토',
        'status' => [
            'pending' => '대기',
            'reviewed' => '검토 완료',
        ],
    ],

    'approvals' => [
        'title' => '승인 대기',
        'description' => '승인자로서 귀하의 조치를 기다리는 트라이얼 목록입니다. 이미 결정했거나 다른 사람에게 지정된 트라이얼은 표시되지 않습니다.',
        'approver' => '승인자',
        'action' => '확인 및 결정',
        'line_config_title' => '귀하의 서명을 기다리는 Line Configuration',
        'line_config_description' => 'Line Configuration Report가 귀하의 서명을 기다리고 있는 트라이얼입니다.',
        'line_config_stage' => '귀하의 서명 대기 중',
        'line_config_stage_badge' => '귀하의 차례: :stage',
        'final_title' => '귀하의 최종 결정을 기다리는 트라이얼',
        'final_description' => '귀하가 승인자로 지정된 트라이얼만 표시됩니다.',
        'sign_action' => '검토 및 서명',
        'summary' => '귀하의 조치 대기 :count건',
        'empty' => '귀하의 승인을 기다리는 트라이얼이 없습니다.',
    ],

    'mixing_queue' => [
        'title' => '대기 중인 Mixing',
        'description' => '이 대기열에서 귀하의 조치를 기다리는 Mixing입니다.',
        'action' => 'Mixing 열기',
        'batch' => 'Batch',
    ],
];
