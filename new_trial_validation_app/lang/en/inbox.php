<?php

// "My Work" inbox: one list of everything the user must do or is waiting for.
return [
    'title' => 'My Work',
    'description' => 'Everything you need to do and everything you are waiting for, longest waiting first.',
    'nav' => 'Needs Me',
    'bell' => [
        'title' => 'Notifications',
        'heading' => 'Needs your action',
        'empty' => 'Nothing needs your action.',
        'open' => 'Open My Work',
    ],
    'todo' => [
        'title' => 'Needs my action',
        'empty' => 'Nothing needs your action right now.',
    ],
    'waiting' => [
        'title' => 'Waiting on others',
        'empty' => 'You are not waiting for any document.',
        'with' => 'Waiting for: :who',
    ],
    'filter' => [
        'all' => 'All',
    ],
    'doc' => [
        'trial' => 'Trial',
        'mixing' => 'Mixing',
        'risk' => 'Risk Assessment',
        'tooling' => 'Check Tooling',
        'improvement' => 'Improvement',
        'line' => 'Line Configuration',
        'im' => 'IM',
        'plan' => 'Validation Plan',
        'delete' => 'Delete request',
    ],
    'action' => [
        'review' => 'Review',
        'approve' => 'Approve',
        'revise' => 'Revise',
        'continue' => 'Continue draft',
        'fill' => 'Fill card',
        'confirm' => 'Confirm',
        'waiting' => 'Waiting',
        'other' => 'Act',
        'acknowledge' => 'Acknowledge',
        'decide' => 'Decide',
    ],
    'act' => 'Act',
    'open' => 'Open',
    'journey' => 'Journey',
    'days' => ':count days',
    'today' => 'Today',
    'overdue' => 'Waiting long',
    'show_all' => 'Show all (:count)',
    'show_less' => 'Show less',
    'count' => ':count items',
];
