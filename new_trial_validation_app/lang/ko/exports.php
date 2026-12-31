<?php

// PDF (resources/views/pdf/*) and Excel exports. On-screen terms are reused
// from report.php / line_config.php; only export-specific text lives here.
return [
    // Carbon translatedFormat() patterns (App\Services\Pdf\ExportFormat).
    'formats' => [
        'datetime' => 'Y년 n월 j일 H:i',
        'date' => 'Y년 n월 j일',
    ],

    'titles' => [
        'approved' => '승인 완료 보고서',
        'rejected' => '반려 보고서',
        'trial_summary' => '트라이얼 요약 보고서',
        'department_review' => '부서별 검토 보고서',
        'audit_print_log' => '출력 감사 로그',
        'line_config_version' => '라인 구성 보고서 — :code (v:version)',
    ],

    'columns' => [
        'fg_code' => '완제품 코드',
        'approved_date' => '승인일',
        'rejected_date' => '반려일',
        'reason' => '사유 / 최종 의견',
        'printed_by' => '출력자',
        'printed_at' => '출력 일시',
        'report_type' => '보고서 유형',
        'review_status' => '검토 상태',
        'pending_department' => '검토 대기 부서',
        'current_step' => '현재 단계',
        'created_date' => '작성일',
    ],

    'empty' => [
        'approved' => '승인 완료된 보고서가 없습니다.',
        'rejected' => '반려된 보고서가 없습니다.',
        'trial_summary' => '트라이얼 데이터가 없습니다.',
        'department_review' => '부서별 검토 데이터가 없습니다.',
        'audit_print_log' => '출력 감사 로그가 없습니다.',
    ],

    'default_report_type' => '보고서',

    'attachments' => [
        'file_not_found' => '파일을 찾을 수 없습니다',
        'number' => '첨부 :number',
        'printed_after' => '첨부 :number, 뒷면에 인쇄됨',
        'open_in_app' => '앱에서 열어 주세요',
        'unreadable' => '이 파일은 인쇄에 포함할 수 없습니다 (손상되었거나 비밀번호로 보호됨).',
        'open_reference' => '앱에서 열기: :reference',
    ],

    'line_config' => [
        'version' => '버전 :version',
        'locked' => '잠금 (읽기 전용)',
        'latest' => '최신',
        'return_prod' => '반송 (PROD)',
        'yes' => '예',
    ],

    'excel' => [
        'sheets' => [
            'info' => '트라이얼 정보',
            'bom' => 'BOM',
            'timeline' => '타임라인',
            'validation' => '검증',
            'weighing' => '계량',
            'review' => '부서별 검토',
            'decision' => '결정',
        ],
        'info_title' => '트라이얼 정보',
        'section' => '구분',
        'reviewer' => '검토자',
        'no_data' => '데이터가 없습니다.',
    ],

    'journey' => [
        'title' => '제품 여정',
        'case' => 'Case',
        'type' => '유형',
        'product' => '제품',
        'fg' => 'FG Code',
        'cohort' => '코호트',
        'status' => 'Case 상태',
        'risk' => '위험도',
        'summary' => '요약',
        'attempts' => 'Trial 시도 횟수',
        'results' => '시도별 결과',
        'avg' => '평균 리드타임(일)',
        'first' => '첫 Trial 날짜',
        'timeline' => '모듈 통합 타임라인',
        'trials' => 'Trial 시도',
        'ipc' => 'IPC 배치',
        'date' => '날짜',
        'module' => '모듈',
        'item' => '문서',
        'detail' => '상세',
        'st' => '상태',
        'lead' => '리드타임(일)',
        'line' => 'Line Configuration',
        'batch' => '배치',
        'run' => 'Run ID',
        'fgb' => 'FG 배치',
        'stage' => '단계',
        'imsnap' => '고정된 IM',
        'outcome' => 'IM 결과',
        'empty' => '아직 데이터가 없습니다.',
        'note' => '이해관계자용 요약입니다. 개인 이름과 내부 메모는 포함되지 않습니다.',
        'kinds' => [
            'assessment' => 'Assessment',
            'plan' => 'Validation Plan',
            'tooling' => 'Check Tooling',
            'trial' => 'Trial',
            'mixing' => 'Mixing',
            'qco' => 'QCO',
            'im' => 'IM',
            'ipc' => 'IPC',
        ],
    ],
];
