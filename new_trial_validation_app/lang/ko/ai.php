<?php

// Rule-based trial bot: answer templates (App\Services\Ai\Bot\BotAnswerComposer).
// Placeholders use :name. Every key must exist in id/en/ko.
return [
    'title' => '트라이얼 어시스턴트',

    'answers' => [
        'my_queue' => [
            'intro' => '현재 처리하실 업무는 다음과 같습니다:',
            'draft' => '이어서 작성하실 초안(Draft) 트라이얼 :count건.',
            'need_revision' => '수정이 필요한(Need Revision) 트라이얼 :count건.',
            'in_progress' => '진행 중인 본인 트라이얼 :count건 (In Review / Ready for Approval), 조치가 필요하지 않습니다.',
            'pending_reviews' => '검토 대기 :count건.',
            'pending_approvals' => '승인 대기 트라이얼 :count건.',
            'empty' => '현재 대기 중인 업무가 없습니다.',
        ],

        'trials_by_status' => [
            'total' => '트라이얼이 총 :total건 있습니다:filter.',
            'none' => '조건에 맞는 트라이얼이 없습니다:filter.',
            'latest' => '최신순:',
            'filter_status' => ' (상태: :status)',
            'filter_type' => ' (제품 유형: :type)',
            'more' => '(상위 :shown건 표시)',
        ],

        'trial_status' => [
            'found' => '트라이얼 :code (:product): 상태 :status, 단계 :step.',
            'pending_with' => '현재 :who 대기 중입니다.',
            'revision' => '수정 차수 :no.',
            'not_found' => '트라이얼 :code 을(를) 찾을 수 없거나 접근 권한이 없습니다.',
        ],

        'stuck_trials' => [
            'total' => ':days일 넘게 진행되지 않은 트라이얼이 :total건 있습니다.',
            'none' => ':days일 넘게 정체된 트라이얼이 없습니다.',
            'item' => ':code (:product) - :status, :who 대기, 최종 수정 :date',
            'nobody' => '담당자 미지정',
        ],

        'not_ok_hotspots' => [
            'intro' => 'NOT OK가 가장 자주 발생하는 파라미터:',
            'item' => ':type / :parameter: 트라이얼 :total건 중 :count건 (:rate%)',
            'none' => '보고할 만큼 뚜렷한 NOT OK 패턴이 아직 없습니다 (그룹당 최소 5건 필요).',
            'scope' => '과거 트라이얼 데이터에서 자동 학습한 결과입니다.',
        ],

        'weighing_norm' => [
            'found' => ':type :section 의 칭량 샘플 간 정상 편차(변동계수)는 약 :median% 입니다. :high% 를 넘으면 이상으로 봅니다. 트라이얼 :n건 기준, 신뢰도 :confidence.',
            'none' => ':type :section 에 대해 신뢰할 만한 칭량 기준이 아직 없습니다 (실제 칭량한 트라이얼 최소 5건 필요).',
            'need_type' => '제품 유형과 구간을 함께 말씀해 주세요. 예: "Tube Packaging 칭량 편차".',
        ],

        'summary' => [
            'intro' => '확인 가능한 트라이얼 요약: 총 :total건 (충전 :filling건, 믹싱 :mixing건).',
            'none' => '확인 가능한 트라이얼이 아직 없습니다.',
        ],

        'my_trials' => [
            'total' => '내가 만든 트라이얼이 :total건 있습니다:filter.',
            'none' => '내가 만든 트라이얼이 없습니다:filter.',
        ],

        'latest_trials' => [
            'intro' => '최신 트라이얼 :count건:filter:',
            'none' => '조건에 맞는 트라이얼이 없습니다:filter.',
        ],

        'search_trials' => [
            'total' => '":keyword" 와(과) 일치하는 트라이얼 :total건:',
            'none' => '":keyword" 와(과) 일치하는 트라이얼이 없거나 접근 권한이 없습니다.',
        ],

        'trial_not_ok' => [
            'intro' => '트라이얼 :code 은(는) 점검한 :total개 항목 중 :count개가 NOT OK입니다:',
            'item' => ':parameter - 결과: :result; 비고: :remark',
            'none' => '트라이얼 :code 에는 NOT OK 항목이 없습니다.',
            'not_validated' => '트라이얼 :code 에는 아직 검증 결과가 없습니다.',
        ],

        'trial_reviews' => [
            'intro' => '트라이얼 :code 검토 현황 (:round차):',
            'done' => ':dept: :who 님이 :date 에 검토 완료',
            'pending' => ':dept: 아직 검토되지 않음, :who 님 대기 중',
            'none' => '트라이얼 :code 은(는) 아직 검토에 제출되지 않았습니다.',
        ],

        'step_duration' => [
            'intro' => '단계별 소요 시간 (과거 트라이얼에서 학습, 일반적 / 지연 기준):',
            'item' => ':stage:scope: 일반적으로 :typical, :slow 초과 시 지연으로 간주 (:n건)',
            'stages' => [
                'prepare' => '트라이얼 준비 (생성부터 제출까지)',
                'review' => '부서 검토',
                'approval' => '최종 승인',
            ],
            'hours' => ':n시간',
            'days' => ':n일',
            'none' => '신뢰할 수 있는 소요 시간 데이터가 아직 충분하지 않습니다 (단계당 최소 5건 필요).',
            'scope' => '과거 트라이얼 데이터에서 자동 학습한 결과입니다.',
        ],

        'how_to' => [
            'choose' => '어떤 방법이 궁금하신가요? 아래 예시를 사용해 보세요:',
            'topics' => [
                'create_trial' => "새 트라이얼 만드는 방법:\n1. Trials > New Trial 메뉴를 엽니다.\n2. 헤더 정보(제품, 범위, 설비, 배치 등)를 입력하고 저장 & 계속을 누릅니다.\n3. Validation, Weighing Packaging, Weighing Filling, Attachments, Review & Submit 순서로 진행합니다.",
                'validation' => "Validation 작성 방법:\n1. 각 항목의 판정(OK, NOT OK, N/A)을 선택합니다.\n2. NOT OK인 경우 결과와 비고는 필수입니다.\n3. 모든 항목을 입력한 후 저장합니다.",
                'weighing' => "Weighing 작성 방법 (Packaging 후 Filling):\n1. 각 샘플의 무게를 입력합니다 (0 이상의 숫자). 더 필요하면 Add Sample을 사용합니다.\n2. 해당 구간을 측정하지 않으면 Skip을 체크합니다.\n3. 저장하면 다음 구간으로 넘어갑니다.",
                'attachments' => "사진 첨부 방법:\n1. Attachments 단계에서 카테고리를 선택합니다.\n2. 사진(JPG/PNG/WEBP/GIF, 파일당 최대 10MB)을 선택하고 업로드합니다.\n3. 트라이얼을 수정할 수 있는 동안에는 사진을 삭제할 수 있습니다.",
                'submit_review' => "검토 제출 방법:\n1. Validation이 완료되었는지 확인하고 Review & Submit 단계를 엽니다.\n2. 검토 부서를 체크하고 담당자를 선택한 뒤 승인자를 선택합니다.\n3. Submit for Review를 클릭합니다.",
                'do_review' => "검토하는 방법:\n1. Need Review 메뉴에서 대기 중인 트라이얼을 클릭합니다.\n2. Report Summary 페이지의 데이터를 확인합니다.\n3. 검토 의견을 작성하고 제출합니다.",
                'approve' => "승인하는 방법:\n1. Need Approval 메뉴에서 본인에게 지정된 트라이얼을 클릭합니다.\n2. Report Summary를 확인한 뒤 Approve, Need Revision, Reject 중 하나를 선택합니다.\n3. 의견과 본인 계정 비밀번호(전자서명)를 입력합니다.",
                'revision' => "Need Revision 처리 방법:\n1. Need Revision 메뉴에서 본인의 트라이얼을 클릭합니다.\n2. 승인자의 의견에 따라 데이터를 수정합니다.\n3. Review & Submit으로 다시 제출합니다.",
            ],
        ],

        'quality_overview' => [
            'denied' => '품질 사이클 데이터에 접근할 권한이 없습니다.',
            'unavailable' => '지금은 품질 사이클 데이터를 읽을 수 없습니다. 나중에 다시 시도해 주세요.',
            'intro' => '볼 수 있는 범위의 품질 사이클 요약(PIE, Trial, IM, IPC):',
        ],

        'ipc_without_im' => [
            'none' => '현재 유효한 IM 없이 IPC가 진행 중인 FG는 없습니다.',
            'found' => '유효한 IM이 없는데 IPC가 진행 중인 FG가 :count개 있습니다:',
            'more' => '…그 외 :count개 FG (Quality Overview 참고).',
        ],

        'process_watch' => [
            'none' => '평소보다 오래 대기 중인 트라이얼이 없습니다.',
            'no_baseline' => '프로세스 시간을 비교할 이력이 아직 충분하지 않습니다.',
            'found' => '지연 기준(이전 사례의 90%)을 넘어 대기 중인 트라이얼 :count건:',
            'line' => ':code, :stage, 현재 :hours시간 (기준 :slow시간)',
            'review' => ':department 리뷰 대기',
            'approval' => '최종 승인 대기',
            'more' => '…그 외 :count건 (Quality Overview 참고).',
            'none_recent' => '새로 지연 기준을 넘은 트라이얼이 없습니다.',
            'stalled' => '그 밖에 :count건은 매우 오래 정체 중입니다 (기준의 4배 초과, 오래된 데이터일 수 있음). Quality Overview를 확인하세요.',
        ],

        'fg_readiness' => [
            'not_found' => '품질 사이클 데이터에서 FG :code을(를) 찾을 수 없습니다.',
            'found' => 'FG :code:name 준비 상태:',
            'journeys' => 'Journey: :list',
            'risk' => '최고 위험도: :risk',
            'trials' => '트라이얼 :count회, 최근 :code',
        ],

        'im_not_effective' => [
            'denied' => 'IM 초안과 검토는 QA 팀만 볼 수 있어 이 계정으로는 답변드릴 수 없습니다.',
            'none' => '현재 IM이 작성되었지만 아직 유효하지 않은 FG는 없습니다.',
            'found' => 'IM이 작성되었지만 아직 유효하지 않은 FG가 :count개 있습니다:',
            'more' => '…그 외 FG :count개 (Instruksi Mutu 참조).',
        ],

        'journey_status' => [
            'not_found' => 'Journey :no을(를) 찾을 수 없거나 접근 권한이 없습니다.',
            'found' => 'Journey :no:name 진행 상황:',
            'status' => 'Case 상태',
            'risk' => 'Risk Assessment',
            'risk_final' => '확정, 위험도 :risk',
            'risk_open' => '진행 중',
            'risk_none' => '아직 없음',
            'no_fg' => 'FG 코드가 아직 없어 IM과 IPC 상태를 읽을 수 없습니다.',
        ],

        'help' => [
            'text' => '저는 트라이얼 어시스턴트입니다. 다음과 같은 질문에 답할 수 있습니다. 아래 예시를 사용해 보세요.',
        ],

        'unknown' => [
            'text' => '음, 무슨 말씀인지 아직 잘 모르겠어요. 저는 트라이얼, 리뷰, 승인, 품질 사이클에 대해 가장 잘 알고 있어요. 관리자가 저를 가르칠 수 있도록 질문을 기록해 두었습니다. 그동안 아래 예시를 사용해 보세요.',
        ],

        'unknown_did_you_mean' => [
            'text' => '음, 의도를 정확히 모르겠어요. 관리자가 저를 가르칠 수 있도록 질문을 기록해 두었습니다. 혹시 아래 중 하나를 의미하셨나요?',
        ],

        'smalltalk' => [
            'greeting' => [
                '안녕하세요! 트라이얼 어시스턴트입니다. 내 업무, 트라이얼 상태, 지연된 트라이얼 중 무엇을 확인할까요?',
                '안녕하세요! 오늘 트라이얼에 대해 도와드릴 일이 있을까요?',
                '안녕하세요, 반갑습니다. 트라이얼, 리뷰, 승인에 대해 편하게 물어보세요.',
            ],
            'test' => [
                '네, 여기 있어요. 아래 예시를 사용해 보세요.',
                '잘 들려요! 트라이얼에 대해 물어보세요. 예를 들면:',
            ],
            'thanks' => [
                '천만에요! 더 확인할 것이 있으면 알려 주세요.',
                '도움이 되어 기뻐요. 언제든 다시 물어보세요.',
            ],
            'bye' => [
                '또 만나요! 필요하시면 언제든 여기 있을게요.',
                '안녕히 가세요, 오늘도 순조로운 하루 되세요!',
            ],
            'ack' => [
                '알겠습니다! 더 확인할 것이 있나요?',
                '네. 다른 질문이 있으면 편하게 물어보세요.',
            ],
        ],
    ],

    'widget' => [
        'reading' => 'AI가 데이터를 읽고 있습니다…',
        'row_hint' => '행을 누르면 자세한 내용을 볼 수 있습니다',
        'understood_as' => '질문을 이렇게 이해했습니다',
        'more' => '외 :n건',
        'thanks_up' => '감사합니다. 이 답변을 학습에 활용하겠습니다.',
        'thanks_down' => '죄송합니다. 답변이 정확하지 않았네요. 기록해 두고 개선하겠습니다. 다른 표현으로 질문하거나 예시를 눌러 보세요.',
        'restart' => '새 대화 시작',
        'placeholder' => '데이터에 대해 무엇이든 질문하세요…',
        'send' => '보내기',
        'close' => '닫기',
        'open' => '어시스턴트 열기',
        'helpful' => '도움이 됨',
        'not_helpful' => '도움이 안 됨',
        'thanks' => '의견 감사합니다.',
        'error' => '오류가 발생했습니다. 다시 시도해 주세요.',
        'try_asking' => '이렇게 물어보세요:',
        'greeting' => '안녕하세요! 권한 범위 안에서 이 앱의 데이터를 찾아 읽어 드립니다: 트라이얼, 믹싱, 어세스먼트, 툴링, 프로젝트, IM, QCO, 완제품 / 벌크 / 포장재 마스터, 고객사, 설비, IPC. 편하게 질문하시거나 아래 예시를 눌러 보세요.',
        'open_trial' => '트라이얼 열기',
        'ai_interpreted' => 'AI가 해석함',
        'ai_interpreted_hint' => '이 질문은 봇의 규칙과 맞지 않아 AI가 가장 가까운 질문 유형을 골랐습니다. 데이터는 AI가 아니라 시스템에서 가져옵니다.',
        'explain' => '더 자연스럽게 설명',
        'explaining' => 'AI가 답변을 다듬는 중…',
        'explain_failed' => 'AI가 지금은 이 답변을 다듬지 못했습니다. 위 답변은 그대로 유효합니다.',
        'explain_expired' => '이 답변은 너무 오래되었습니다. 다시 질문해 설명을 받으세요.',
        'explained_by_ai' => '위 사실을 바탕으로 AI가 작성함',
        'explained_by_ai_hint' => 'AI는 시스템의 사실을 문장으로 다시 쓸 뿐이며, 숫자와 코드는 추가하거나 바꾸지 않습니다.',
        'scan_by_ai' => '아래 데이터 행을 AI가 읽고 답변함',
        'scan_by_ai_hint' => 'AI는 시스템이 찾은 행만 읽습니다. 아래 데이터와 비교해 주세요.',
        'scan_reading' => '찾은 데이터를 AI가 읽는 중…',
        'row_details' => '이 행의 상세 보기',
        'next_steps' => '다음 단계:',
    ],

    'followups' => [
        'ask' => [
            'trial_status' => '이 트라이얼 상태',
            'trial_not_ok' => '왜 NOT OK가 있나요?',
            'trial_reviews' => '아직 리뷰하지 않은 곳은?',
            'process_watch' => '평소보다 오래 대기',
            'ipc_without_im' => '유효한 IM 없는 IPC',
            'im_not_effective' => '아직 유효하지 않은 IM',
            'quality_overview' => '품질 사이클 요약',
            'step_duration' => '각 단계는 보통 얼마나 걸리나요?',
            'stuck_trials' => '지연된 트라이얼',
        ],
        'questions' => [
            'trial_status' => ':code 상태',
            'trial_not_ok' => ':code 왜 NOT OK인가요?',
            'trial_reviews' => ':code 검토자 누구야?',
            'process_watch' => '평소보다 오래 대기 중인 트라이얼은?',
            'ipc_without_im' => '유효한 IM 없이 IPC가 진행 중인 FG는?',
            'im_not_effective' => '아직 유효하지 않은 IM은?',
            'quality_overview' => '품질 사이클 요약해 줘',
            'step_duration' => '리뷰는 보통 얼마나 걸려요?',
            'stuck_trials' => '14일 넘게 지연된 트라이얼은?',
        ],
        'link' => [
            'report' => 'Report Summary 열기',
            'readiness' => '제품 준비 상태 열기',
            'overview' => 'Quality Overview 열기',
        ],
    ],

    'confidence' => [
        'rendah' => '낮음',
        'sedang' => '보통',
        'tinggi' => '높음',
    ],

    'examples' => [
        'table_search' => '포장재 tube 50 ml 찾아줘',
        'data_types' => '이번 달 포장 유형별 트라이얼 수는?',
        'data_customers' => '어세스먼트가 가장 많은 고객사는?',
        'data_machines' => '올해 트라이얼에 가장 많이 사용된 설비는?',
        'my_queue' => '오늘 제 업무가 무엇인가요?',
        'trials_by_status' => 'In Review 상태의 트라이얼은 몇 건인가요?',
        'trial_status' => 'TRIAL-20260914-124439-QF1D 상태',
        'stuck_trials' => '14일 넘게 정체된 트라이얼은 무엇인가요?',
        'not_ok_hotspots' => '가장 자주 NOT OK가 나오는 파라미터는?',
        'weighing_norm' => 'Tube Packaging 정상 칭량 편차는 얼마인가요?',
        'summary' => '전체 트라이얼 요약 보여줘',
        'my_trials' => 'Draft 상태의 내 트라이얼 보여줘',
        'latest_trials' => '최신 트라이얼 5건 보여줘',
        'search_trials' => 'Tube 트라이얼 찾아줘',
        'trial_not_ok' => 'TRIAL-20260914-124439-QF1D 은(는) 왜 NOT OK야?',
        'trial_reviews' => 'TRIAL-20260914-124439-QF1D 검토자 누구야?',
        'step_duration' => '검토는 보통 얼마나 걸려?',
        'quality_overview' => '품질 사이클을 요약해 줘',
        'process_watch' => '평소보다 오래 대기 중인 트라이얼은?',
        'ipc_without_im' => '유효한 IM 없이 IPC가 진행 중인 FG는?',
        'fg_readiness' => 'FG 605705010 준비 상태는?',
        'im_not_effective' => '아직 유효하지 않은 IM은?',
        'journey_status' => 'PJ-NPD-2612-001은 어디까지 진행됐어?',
        'how_to' => '새 트라이얼은 어떻게 만들어?',
    ],

    'how_to_examples' => [
        'create_trial' => '새 트라이얼은 어떻게 만들어?',
        'validation' => '검증은 어떻게 작성해?',
        'weighing' => '칭량은 어떻게 입력해?',
        'attachments' => '첨부 사진은 어떻게 올려?',
        'submit_review' => '검토 제출 방법은?',
        'do_review' => '검토하는 방법은?',
        'approve' => '승인하는 방법은?',
        'revision' => '수정 요청은 어떻게 처리해?',
    ],
];
