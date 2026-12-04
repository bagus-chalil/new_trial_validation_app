<?php

return [
    'title' => '품질 개요',
    'subtitle' => '전체 품질 라이프사이클(PIE, Trial, IM, IPC)을 한 화면에서 봅니다. 모든 수치는 원천 거래에서 계산됩니다.',
    'open_readiness' => '제품 준비 현황 열기',
    'open_journey' => '제품 여정',
    'ipc_unavailable' => '현재 IPC 데이터를 읽을 수 없습니다. IPC 수치가 불완전합니다.',
    'updated' => ':time 갱신',

    'kpi' => [
        'tracked' => '추적 중인 FG',
        'trial' => '진행 중인 Trial',
        'im' => '유효한 IM',
        'ipc' => 'IPC 진행',
        'attention' => '확인 필요',
        'loops' => '열려 있는 피드백 루프',
        'ipc_issue' => 'IPC 결과 FAIL / REVIEW',
        'low_risk' => '전체 Trial 없는 Low Risk',
    ],

    'lifecycle' => [
        'title' => '품질 라이프사이클',
        'subtitle' => '단계별 FG 상태 분포입니다. 단계를 누르면 필터가 적용된 표가 열립니다.',
        'pie' => 'PIE 프로젝트',
        'trial' => 'Trial 검증',
        'im' => '작업 지침 (QA)',
        'ipc' => '공정 관리 (IPC)',
        'feedback' => '품질 감시: 이탈 / NCR → 평가 → 개선 → 재검증 → IM 개정 (조건부)',
    ],

    'health' => [
        'title' => '흐름 상태',
        'hint' => '각 단계를 통과한 FG 비율의 평균입니다. 참고용이며 공식 KPI가 아닙니다.',
        'gate' => [
            'pie' => '계획 준비',
            'trial' => 'Trial 통과',
            'im' => 'IM 유효',
            'ipc' => 'IPC 진행',
        ],
    ],

    'attention' => [
        'title' => '확인 필요',
        'subtitle' => '데이터에서 계산한 단순 규칙이며 AI의 추측이 아닙니다.',
        'empty' => '현재 확인이 필요한 항목이 없습니다.',
        'more' => '외 FG :count건',
        'severity' => ['high' => '높음', 'medium' => '보통', 'low' => '정보'],
        'ipc_fail' => [
            'title' => 'IPC 결과 FAIL',
            'hint' => 'IM 규칙 결과가 FAIL인 IPC 실행이 있습니다. 확인 후 피드백 루프를 검토하세요.',
        ],
        'ipc_without_im' => [
            'title' => '유효한 IM 없이 IPC 진행',
            'hint' => '진행 중인 실행이 있으나 고정할 유효한 IM이 없습니다.',
        ],
        'loop_open' => [
            'title' => '열려 있는 피드백 루프',
            'hint' => '아직 종료되지 않은 품질 후속 조치가 있습니다.',
        ],
        'trial_stuck' => [
            'title' => 'Trial 후속 조치 필요',
            'hint' => '최근 Trial이 수정 필요, 반려 또는 실패 상태입니다.',
        ],
        'ready_for_im' => [
            'title' => 'IM 작성 가능',
            'hint' => 'Trial은 통과했지만 IM이 아직 발행되지 않았습니다.',
        ],
        'ready_for_ipc' => [
            'title' => 'IM 유효, IPC 미시작',
            'hint' => '유효한 IM으로 생산할 준비가 된 제품입니다.',
        ],
    ],

    'ai' => [
        'title' => 'AI 모니터',
        'subtitle' => '위 수치를 쉬운 말로 설명합니다. 읽기를 돕는 용도이며 AI는 계산하거나 결정하지 않습니다.',
        'button' => 'AI 요약 작성',
        'button_again' => '다시 작성',
        'busy' => 'AI가 읽는 중...',
        'wait_hint' => '최대 1-2분 걸릴 수 있습니다 (AI 서버는 한 번에 하나씩 처리합니다).',
        'label' => 'AI 요약 (제안)',
        'disabled' => '이 서버에서는 AI 요약이 활성화되지 않았습니다. "확인 필요" 목록은 그대로 적용됩니다.',
        'cached' => '마지막 요약 (데이터 변경 없음)',
    ],

    'facts' => [
        'tracked' => '추적 중인 FG는 :count건입니다.',
        'stages' => 'Trial은 FG :trial건, 유효한 IM은 FG :im건, IPC는 FG :ipc건에서 진행 중입니다.',
        'health' => '흐름 상태 점수(각 단계 통과 FG 비율의 평균)는 100점 만점에 :score점입니다.',
        'ipc_unavailable' => '현재 IPC 데이터를 읽을 수 없어 IPC 수치가 불완전합니다.',
        'loops' => '열려 있는 품질 피드백 루프가 :count건 있습니다.',
        'ipc_outcomes' => 'IM 대비 IPC 결과: FAIL :fail건, REVIEW :review건.',
        'attention' => ':label: FG :count건 (예시 코드: :codes).',
        'no_attention' => '확인 규칙에 해당하는 FG가 없습니다.',
        'watch' => '과거 이력에서 학습한 지연 기준보다 오래 대기 중인 트라이얼이 :count건 있습니다 (예시 코드: :codes).',
    ],

    // 프로세스 모니터: 참고용이며 자동 알림은 보내지 않습니다.
    'watch' => [
        'title' => '프로세스 모니터',
        'subtitle' => '같은 단계에서 이전 사례의 90%보다 오래 대기 중인 트라이얼입니다. 확인용 메모이며 알림은 보내지 않습니다.',
        'empty' => '평소보다 오래 대기 중인 트라이얼이 없습니다.',
        'no_baseline' => '프로세스 시간을 비교할 이력이 아직 충분하지 않습니다.',
        'review' => ':department 리뷰 대기 중',
        'approval' => '최종 승인 대기 중',
        'waited' => ':hours시간째',
        'usual' => '지연 기준 :slow시간, 보통 :typical시간',
        'more' => '외 :count건',
        'stalled' => '장기 정체: 지연 기준의 :ratio배를 넘게 대기 중인 트라이얼 :count건 (오래된 데이터일 수 있어 확인 필요).',
        'stalled_more' => '+:count건 더 정체',
        'empty_recent' => '새로 지연 기준을 넘은 트라이얼이 없습니다.',
    ],
];
