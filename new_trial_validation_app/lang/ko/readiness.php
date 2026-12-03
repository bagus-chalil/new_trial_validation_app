<?php

return [
    'title' => '제품 준비 현황',
    'description' => 'FG Code별로 PIE, Trial, IM, IPC 준비 상태를 한 줄로 보여 줍니다. 셀을 누르거나 행을 열면 원본 문서를 볼 수 있습니다.',
    'search' => 'FG Code 또는 제품명 검색',
    'ipc_unavailable' => '지금은 IPC 데이터를 읽을 수 없습니다. IPC 열이 완전하지 않습니다.',
    'empty' => '이 필터에 맞는 FG가 아직 없습니다.',
    'cards' => [
        'tracked' => '추적 중인 FG',
        'trial_in_review' => '진행 중인 Trial',
        'im_effective' => '유효한 IM',
        'ipc_active' => '진행 중인 IPC',
    ],
    'columns' => [
        'fg' => 'FG Code',
        'pie' => 'PIE',
        'trial' => 'Trial',
        'im' => 'IM',
        'ipc' => 'IPC',
    ],
    'filters' => [
        'risk' => '위험도',
        'cohort' => '코호트',
    ],
    'cohort' => [
        'eligible' => '대상',
        'historical' => '과거 데이터',
    ],
    'state' => [
        'pie' => [
            'na' => 'N/A',
            'none' => '계획 없음',
            'in_progress' => '진행 중',
            'ready' => '준비됨',
        ],
        'trial' => [
            'na' => 'N/A',
            'pending' => '미제출',
            'in_review' => '검토 중',
            'revision' => '수정 필요',
            'rejected' => '반려',
            'waiting_client' => '고객 대기',
            'fail' => 'Fail',
            'pass' => 'Pass',
            'pass_client' => '고객 승인 조건부 Pass',
        ],
        'im' => [
            'not_issued' => '미발행',
            'draft' => '초안',
            'in_review' => '검토 중',
            'scheduled' => '예약됨',
            'effective' => '유효',
            'superseded' => '대체됨',
        ],
        'ipc' => [
            'unavailable' => '사용 불가',
            'not_started' => '시작 전',
            'active' => '진행 중',
            'complete' => '완료',
        ],
    ],
    'detail' => [
        'cases' => 'Case',
        'trials' => 'Trial',
        'attempts' => ':count회 시도',
        'im_revisions' => 'IM 개정',
        'ipc_batches' => 'IPC 배치',
        'ipc_summary' => '배치 :total개, 진행 중 :active개',
        'ipc_last' => '최근: :batch (:stage)',
        'ipc_issues' => 'IM 결과: FAIL :fail, REVIEW :review',
        'ipc_note' => '배치와 Run ID 상세는 Case 페이지에 있습니다.',
        'none' => '원본 데이터가 없습니다.',
    ],

    'low_risk' => [
        'title' => 'Low Risk (별도 관리)',
        'total' => 'Low Risk FG',
        'no_trial' => 'Trial 없음',
        'avoided' => '절감된 검증',
        'hint' => '절감 = 이미 사용 중(유효한 IM 또는 IPC 배치)인 Trial 없는 Low Risk FG입니다.',
    ],
    'loops_open' => '열린 루프 :count건',
];
