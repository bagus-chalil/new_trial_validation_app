<?php

// Rule-based trial bot: answer templates (App\Services\Ai\Bot\BotAnswerComposer).
// Placeholders use :name. Every key must exist in id/en/ko.
return [
    'title' => 'Trial Assistant',

    'answers' => [
        'my_queue' => [
            'intro' => 'Here is what is on your plate right now:',
            'draft' => ':count Draft trial(s) for you to continue.',
            'need_revision' => ':count Need Revision trial(s) for you to fix.',
            'in_progress' => ':count of your trial(s) are in progress (In Review / Ready for Approval), nothing for you to do.',
            'pending_reviews' => ':count review(s) waiting for you.',
            'pending_approvals' => ':count trial(s) waiting for your approval.',
            'item' => ':code (:product), last updated :date.',
            'oldest' => '(showing the :shown untouched the longest)',
            'empty' => 'Nothing is waiting for you right now.',
        ],

        'trials_by_status' => [
            'total' => 'There are :total trial(s):filter.',
            'none' => 'No matching trials:filter.',
            'latest' => 'Latest:',
            'filter_status' => ' with status :status',
            'filter_type' => ' for product type :type',
            'more' => '(showing the top :shown)',
        ],

        'trial_status' => [
            'found' => 'Trial :code (:product): status :status, step :step.',
            'pending_with' => 'Currently waiting for :who.',
            'revision' => 'Revision no. :no.',
            'not_found' => 'Trial :code was not found or you do not have access to it.',
        ],

        'stuck_trials' => [
            'total' => ':total trial(s) have not moved for more than :days days.',
            'none' => 'No trials are stuck for more than :days days.',
            'item' => ':code (:product) - :status, waiting for :who, last updated :date',
            'nobody' => 'no assignee yet',
        ],

        'not_ok_hotspots' => [
            'intro' => 'Parameters that most often come out NOT OK:',
            'item' => ':type / :parameter: :count of :total trials (:rate%)',
            'none' => 'No NOT OK pattern is strong enough to report yet (at least 5 trials per group are needed).',
            'scope' => 'Based on automatic learning from past trial data.',
        ],

        'weighing_norm' => [
            'found' => 'For :type :section, the normal spread between weighing samples (coefficient of variation) is about :median%. Above :high% is considered unusual. Based on :n trials, confidence :confidence.',
            'none' => 'There is no reliable weighing norm for :type :section yet (at least 5 trials that actually weighed are needed).',
            'need_type' => 'Please name the product type and section, e.g. "weighing spread Tube Packaging".',
        ],

        'summary' => [
            'intro' => 'Summary of the trials you can see: :total in total (:filling filling, :mixing mixing).',
            'none' => 'There are no trials you can see yet.',
        ],

        'my_trials' => [
            'total' => 'You created :total trial(s):filter.',
            'none' => 'You have not created any trial:filter.',
        ],

        'latest_trials' => [
            'intro' => 'The :count newest trial(s):filter:',
            'none' => 'No matching trials:filter.',
        ],

        'search_trials' => [
            'total' => ':total trial(s) match ":keyword":',
            'none' => 'No trial matches ":keyword" (or you do not have access to it).',
        ],

        'trial_not_ok' => [
            'intro' => 'Trial :code has :count NOT OK parameter(s) out of :total checked:',
            'item' => ':parameter - result: :result; remark: :remark',
            'none' => 'Trial :code has no NOT OK parameters.',
            'not_validated' => 'Trial :code has no validation results yet.',
        ],

        'trial_reviews' => [
            'intro' => 'Review status of trial :code (round :round):',
            'done' => ':dept: reviewed by :who on :date',
            'pending' => ':dept: not reviewed yet, waiting for :who',
            'none' => 'Trial :code has not been submitted for review.',
        ],

        'step_duration' => [
            'intro' => 'How long each stage takes (learned from past trials, typical / slow):',
            'item' => ':stage:scope: typically :typical, considered slow beyond :slow (:n trials)',
            'stages' => [
                'prepare' => 'Trial preparation (created until submitted)',
                'review' => 'Department review',
                'approval' => 'Final approval',
            ],
            'hours' => ':n hours',
            'days' => ':n days',
            'none' => 'There is not enough reliable duration data yet (needs at least 5 trials per stage).',
            'scope' => 'Based on automatic learning from past trial data.',
        ],

        'quality_overview' => [
            'denied' => 'You do not have access to the quality cycle data.',
            'unavailable' => 'The quality cycle data cannot be read right now. Please try again later.',
            'intro' => 'Quality cycle summary (PIE, Trial, IM, IPC) for what you can see:',
        ],

        'ipc_without_im' => [
            'none' => 'No FG currently has IPC running without an effective IM.',
            'found' => ':count FG have IPC running while no IM is effective:',
            'more' => '...and :count more FG (see Quality Overview).',
        ],

        'process_watch' => [
            'none' => 'No trial is waiting longer than usual.',
            'no_baseline' => 'There is not enough history yet to compare process times.',
            'found' => ':count trials are waiting longer than the slow threshold (90% of earlier cases):',
            'line' => ':code, :stage, :hours h so far (threshold :slow h)',
            'review' => 'waiting for :department review',
            'approval' => 'waiting for final approval',
            'more' => '…and :count more trials (see Quality Overview).',
            'none_recent' => 'No trial has newly passed the slow threshold.',
            'stalled' => 'Also, :count trials are stalled for a very long time (over 4 times the threshold, often stale data); see Quality Overview.',
        ],

        'fg_readiness' => [
            'not_found' => 'FG :code was not found in the quality cycle data.',
            'found' => 'Readiness of FG :code:name:',
            'journeys' => 'Journey: :list',
            'risk' => 'Highest risk: :risk',
            'trials' => ':count trial attempts, latest :code',
        ],

        'im_not_effective' => [
            'denied' => 'IM drafts and reviews are only visible to the QA team, so I cannot answer this for your account.',
            'none' => 'No FG has an IM that is created but not yet effective right now.',
            'found' => ':count FG have an IM that is created but not yet effective:',
            'more' => '…and :count more FG (see Instruksi Mutu).',
        ],

        'journey_status' => [
            'not_found' => 'Journey :no was not found or you have no access to it.',
            'found' => 'Where Journey :no stands:name:',
            'status' => 'Case status',
            'risk' => 'Risk Assessment',
            'risk_final' => 'final, risk :risk',
            'risk_open' => 'still in progress',
            'risk_none' => 'none yet',
            'no_fg' => 'There is no FG code yet, so the IM and IPC status cannot be read.',
        ],

        'help' => [
            'text' => 'I am the trial assistant. I can answer the following, try one of these examples:',
        ],

        'unknown' => [
            'text' => 'Hmm, I did not quite catch that. I can explain how to use the app, look up data and help you fill in some forms. I noted your question so I can learn from it. Meanwhile, try one of these:',
        ],

        'unknown_did_you_mean' => [
            'text' => 'Hmm, I am not sure what you meant. I noted your question so an admin can teach me. Did you mean one of these?',
        ],

        'smalltalk' => [
            'greeting' => [
                'Hello! I am the trial assistant. Want to check your work, a trial status, or trials that are stuck?',
                'Hi! Anything about trials I can help with today?',
                'Hello, nice to see you. Just ask about trials, reviews or approvals.',
            ],
            'test' => [
                'I am here and ready to help. Try one of these:',
                'Loud and clear! Ask me about trials, for example:',
            ],
            'thanks' => [
                'You are welcome! Let me know if you want to check anything else.',
                'Glad to help. Ask again anytime.',
            ],
            'bye' => [
                'See you! I am here whenever you need me.',
                'Bye, have a smooth day at work!',
            ],
            'ack' => [
                'Got it! Anything else to check?',
                'Okay. If you have another question, just ask.',
            ],
        ],
    ],

    // Answers from the user manual (App\Services\Ai\Bot\Guides); the guides themselves are in resources/ai/guides.
    'guide' => [
        'who' => 'Who can do this: :who',
        'notes' => 'Note:',
        'no_access' => 'Your account does not have access to this step yet, so please ask a colleague who does.',
        'open_page' => 'Open the page',
        'fill_by_chat' => 'Fill it in by chat now',
        'choose' => 'I have not found a fitting guide for that yet. I noted your question so I can learn from it. Maybe one of these is what you need:',
        'near' => 'I am not sure which guide you mean. Is it one of these?',
        'fact_question' => 'Question: :question',
        'fact_previous' => 'Previous question: :question',
        'fact_related' => 'Related guides (titles only): :titles',
        'fact_allowed' => 'The asker has access to: :title',
        'fact_denied' => 'The asker does NOT have access to: :title',
    ],

    'banner' => [
        'title' => 'The Trial Assistant is ready to help you',
        'body' => 'Ask about trials, FG, bulk, customers, machines or tooling in everyday language. The assistant finds the data and shows where it comes from.',
        'hint' => 'Rate the answers with a thumb so the assistant keeps learning. You can always find it at the bottom right.',
        'open' => 'Try it now',
        'close' => 'Close this announcement',
    ],

    'widget' => [
        'guide_reading' => 'AI is reading the manual…',
        'guide_by_ai' => 'Answered by AI from the app manual',
        'guide_by_ai_hint' => 'AI answers only from the manual of this app. The full steps can be opened below.',
        'full_guide' => 'Show the full steps',
        'more_examples' => 'More examples',
        'form' => [
            'progress' => ':n of :total',
            'save' => 'Save',
            'cancel' => 'Cancel',
            'skip' => 'Skip',
            'edit' => 'Change',
            'placeholder' => 'Write your answer here…',
            'placeholder_confirm' => 'Write what to correct, or press Save…',
        ],
        'reading' => 'One moment, I am looking up the answer…',
        'row_hint' => 'Press a row to see the details',
        'understood_as' => 'How I understood your question',
        'more' => 'and :n more',
        'thanks_up' => 'Thank you. I will learn from this answer.',
        'thanks_down' => 'Sorry, that answer missed the mark. I have noted it and will improve. Try other words, or press one of the examples.',
        'restart' => 'Start a new conversation',
        'placeholder' => 'Ask how to use the app or about its data…',
        'send' => 'Send',
        'close' => 'Close',
        'open' => 'Open assistant',
        'helpful' => 'Helpful',
        'not_helpful' => 'Not helpful',
        'thanks' => 'Thanks for the feedback.',
        'error' => 'Something went wrong. Please try again.',
        'try_asking' => 'Try asking:',
        'greeting' => 'Hello! I know how this app works and can read its data within your access rights. Just ask in everyday words: how to do something, what a term means, or what the data says. We can also fill in some forms together here.',
        'open_trial' => 'Open trial',
        'ai_interpreted' => 'Interpreted by AI',
        'ai_interpreted_hint' => 'This question did not match the bot’s rules, so AI picked the closest question type. The data still comes from the system, not from the AI.',
        'explain' => 'Explain more naturally',
        'explaining' => 'AI is wording the answer…',
        'explain_failed' => 'AI could not reword this answer right now. The answer above still stands.',
        'explain_expired' => 'This answer is too old. Ask again to have it explained.',
        'explained_by_ai' => 'Worded by AI from the facts above',
        'explained_by_ai_hint' => 'AI only rewords the system’s facts into sentences; numbers and codes are never added or changed.',
        'scan_by_ai' => 'Read by AI from the rows below',
        'scan_by_ai_hint' => 'AI only reads the rows the system found. Please compare with the data below.',
        'scan_reading' => 'AI is reading the rows found…',
        'row_details' => 'Show the details of this row',
        'next_steps' => 'Next steps:',
    ],

    'followups' => [
        'ask' => [
            'trial_status' => 'Status of this trial',
            'trial_not_ok' => 'Why is anything NOT OK?',
            'trial_reviews' => 'Who has not reviewed yet?',
            'process_watch' => 'Trials waiting longer',
            'ipc_without_im' => 'IPC without an effective IM',
            'im_not_effective' => 'IMs not yet effective',
            'quality_overview' => 'Quality cycle summary',
            'step_duration' => 'How long does each stage usually take?',
            'stuck_trials' => 'Stuck trials',
            'my_queue_detail' => 'Show the details',
        ],
        'questions' => [
            'trial_status' => 'Status of :code',
            'trial_not_ok' => 'Why is :code NOT OK?',
            'trial_reviews' => 'Who has not reviewed :code yet?',
            'process_watch' => 'Which trials are waiting longer than usual?',
            'ipc_without_im' => 'Which FG has IPC running without an effective IM?',
            'im_not_effective' => 'Which IMs are not effective yet?',
            'quality_overview' => 'Summarize the quality cycle',
            'step_duration' => 'How long does review usually take?',
            'stuck_trials' => 'Which trials have been stuck for more than 14 days?',
            'my_queue_detail' => 'Show the details of my tasks',
        ],
        'link' => [
            'report' => 'Open Report Summary',
            'readiness' => 'Open Product Readiness',
            'overview' => 'Open Quality Overview',
        ],
    ],

    'confidence' => [
        'rendah' => 'low',
        'sedang' => 'medium',
        'tinggi' => 'high',
    ],

    // First screen of the chat (bot-widget.tsx).
    'starters' => [
        'getting_started' => 'I am new here, where do I start?',
        'how_customer' => 'How do I add a customer?',
        'form_customer' => 'Help me add a new customer',
        'form_weighing' => 'Help me enter weighing results',
        'my_queue' => 'What are my tasks today?',
        'data_types' => 'How many trials per packaging type this month?',
        'stuck_trials' => 'Which trials have been stuck for more than 14 days?',
    ],

    'examples' => [
        'table_search' => 'Find packaging material tube 50 ml',
        'data_types' => 'How many trials per packaging type this month?',
        'data_customers' => 'Which customer has the most assessments?',
        'data_machines' => 'Which machine is used most in trials this year?',
        'my_queue' => 'What are my tasks today?',
        'trials_by_status' => 'How many trials are In Review?',
        'trial_status' => 'Status of TRIAL-20260914-124439-QF1D',
        'stuck_trials' => 'Which trials have been stuck for more than 14 days?',
        'not_ok_hotspots' => 'Which parameters fail the most?',
        'weighing_norm' => 'What is the normal weighing spread for Tube Packaging?',
        'summary' => 'Give me a summary of all trials',
        'my_trials' => 'Show my trials that are Draft',
        'latest_trials' => 'Show the 5 latest trials',
        'search_trials' => 'Search trials Tube',
        'trial_not_ok' => 'Why is TRIAL-20260914-124439-QF1D NOT OK?',
        'trial_reviews' => 'Who has not reviewed TRIAL-20260914-124439-QF1D yet?',
        'step_duration' => 'How long does review usually take?',
        'quality_overview' => 'Summarize the quality cycle',
        'process_watch' => 'Which trials are waiting longer than usual?',
        'ipc_without_im' => 'Which FG has IPC running without an effective IM?',
        'fg_readiness' => 'How ready is FG 605705010?',
        'im_not_effective' => 'Which IMs are not effective yet?',
        'journey_status' => 'How far along is PJ-NPD-2612-001?',
        'how_to' => 'How do I create a new trial?',
    ],
];
