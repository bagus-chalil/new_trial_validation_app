<?php

return [
    /*
    | Contract version of the trial document produced by `ai:export`.
    | Bump when resources/ai/trial_document.schema.json changes shape.
    */
    'schema_version' => '1.0',

    /*
    | People (emails/names) are always pseudonymized. Product identity is
    | internal-only by default; flip these before sending data to an external
    | model provider.
    */
    'anonymize_product' => (bool) env('AI_ANONYMIZE_PRODUCT', false),
    'include_bom' => (bool) env('AI_INCLUDE_BOM', true),

    'export_disk_path' => 'ai-export',

    /*
    | Written insights ("Tulis ringkasan AI" on the trial Report Summary). This app is only a
    | consumer: it sends a `kind` plus rule-based, anonymised facts to the Vision Service's
    | POST /api/insights/summarize, which owns the prompt. OFF by default, so a server whose Vision
    | Service has not been updated (or is not reachable) shows only the rule-based points.
    */
    'insights' => [
        'enabled' => (bool) env('VISION_INSIGHTS_ENABLED', false),
        'base_url' => env('VISION_SERVICE_URL', 'http://127.0.0.1:8000'),
        'timeout' => (int) env('VISION_LLM_TIMEOUT', 150),
        'connect_timeout' => (int) env('VISION_CONNECT_TIMEOUT', 5),
    ],

    /*
    | Bot: when the rule-based recognizer returns `unknown`, ask the Vision Service to pick ONE intent
    | from a closed list (POST /api/insights/route). Only active when `insights.enabled` is also on.
    | The app validates the pick again and runs its own read-only tool; a miss falls back to
    | "did you mean". `min_confidence` below this = miss.
    */
    'bot_route' => [
        'enabled' => (bool) env('BOT_LLM_ROUTE_ENABLED', true),
        'min_confidence' => (float) env('BOT_LLM_ROUTE_MIN_CONFIDENCE', 0.6),
        'per_minute' => (int) env('BOT_LLM_ROUTE_PER_MINUTE', 15),
        'cache_seconds' => (int) env('BOT_LLM_ROUTE_CACHE_SECONDS', 3600),
        'lock_wait_seconds' => (int) env('BOT_LLM_ROUTE_LOCK_WAIT', 8),
        'timeout' => (int) env('BOT_LLM_ROUTE_TIMEOUT', 40),
    ],

    /*
    | Bot: free data questions ("trial Tube bulan ini per risiko"). The Vision Service translates the
    | question into a plan over a closed catalog (POST /api/insights/query); the app validates the plan and
    | runs it read-only with the user's own access rights. Off whenever `insights.enabled` is off.
    */
    'bot_data' => [
        'enabled' => (bool) env('BOT_DATA_ENABLED', true),
        'min_confidence' => (float) env('BOT_DATA_MIN_CONFIDENCE', 0.6),
        'per_minute' => (int) env('BOT_DATA_PER_MINUTE', 10),
        'cache_seconds' => (int) env('BOT_DATA_CACHE_SECONDS', 3600),
        'lock_wait_seconds' => (int) env('BOT_DATA_LOCK_WAIT', 8),
        'timeout' => (int) env('BOT_DATA_TIMEOUT', 40),
    ],

    /*
    | Bot: search in the tables themselves ("supplier box X siapa"). The Vision Service picks tables and words
    | (POST /api/insights/scan), the app searches read-only with the user's own access rights, and the found
    | rows are read by the AI to answer. Without the AI the words of the question are searched as they are.
    */
    'bot_scan' => [
        'enabled' => (bool) env('BOT_SCAN_ENABLED', true),
        'min_confidence' => (float) env('BOT_SCAN_MIN_CONFIDENCE', 0.5),
        'per_minute' => (int) env('BOT_SCAN_PER_MINUTE', 10),
        'cache_seconds' => (int) env('BOT_SCAN_CACHE_SECONDS', 3600),
        'lock_wait_seconds' => (int) env('BOT_SCAN_LOCK_WAIT', 8),
        'timeout' => (int) env('BOT_SCAN_TIMEOUT', 40),
    ],

    /*
    | Bot: questions about using the app are answered from the manual in `resources/ai/guides`. The AI picks the
    | guide when the wording leaves doubt (POST /api/insights/guide) and words the answer (kind `guide_answer`).
    | Without the AI the written steps are shown.
    */
    'bot_guide' => [
        'enabled' => (bool) env('BOT_GUIDE_AI_ENABLED', true),
        'min_confidence' => (float) env('BOT_GUIDE_MIN_CONFIDENCE', 0.6),
        'per_minute' => (int) env('BOT_GUIDE_PER_MINUTE', 15),
        'cache_seconds' => (int) env('BOT_GUIDE_CACHE_SECONDS', 86400),
        'lock_wait_seconds' => (int) env('BOT_GUIDE_LOCK_WAIT', 8),
        'timeout' => (int) env('BOT_GUIDE_TIMEOUT', 40),
    ],

    /*
    | Bot: filling in a form by chat (customer, brand, improvement, weighing). `ai` lets the AI copy values out of
    | a sentence (POST /api/insights/fill); without it the bot asks field by field.
    */
    'bot_form' => [
        'enabled' => (bool) env('BOT_FORM_ENABLED', true),
        'ai' => (bool) env('BOT_FORM_AI_ENABLED', true),
        'timeout' => (int) env('BOT_FORM_TIMEOUT', 30),
        'ttl' => 3600,
    ],

    /*
    | Bot: nightly self-study (`ai:bot-learn`). Questions nobody could answer are read again by the AI and
    | only remembered above this stricter confidence.
    */
    'bot_learn' => [
        'min_confidence' => (float) env('BOT_LEARN_MIN_CONFIDENCE', 0.85),
    ],

    /*
    | Forms: "Rapikan dengan AI" under free-text fields. Off whenever `insights.enabled` is off.
    */
    'form_assist' => [
        'enabled' => (bool) env('FORM_ASSIST_ENABLED', true),
        'timeout' => (int) env('FORM_ASSIST_TIMEOUT', 60),
        'lock_wait_seconds' => (int) env('FORM_ASSIST_LOCK_WAIT', 10),
    ],

    /*
    | Bot: "Jelaskan lebih natural". The facts of the rule-based answer are reworded as a conversational
    | paragraph by the Vision Service (kind `bot_answer`), cached and throttled; off whenever
    | `insights.enabled` is off. The template answer is always shown first.
    |
    | `auto` (BOT_NATURAL_AUTO): the widget asks for the reworded version by itself right after showing the
    | template answer (no click), for answers up to `auto_max_chars`. It never delays the template answer; a
    | failure, throttle or busy model is silent and leaves the manual button in place.
    */
    'bot_natural' => [
        'enabled' => (bool) env('BOT_NATURAL_ENABLED', true),
        'auto' => (bool) env('BOT_NATURAL_AUTO', true),
        'auto_max_chars' => (int) env('BOT_NATURAL_AUTO_MAX_CHARS', 700),
        'per_minute' => (int) env('BOT_NATURAL_PER_MINUTE', 15),
        'cache_seconds' => (int) env('BOT_NATURAL_CACHE_SECONDS', 1800),
        'lock_wait_seconds' => (int) env('BOT_NATURAL_LOCK_WAIT', 8),
        'timeout' => (int) env('BOT_NATURAL_TIMEOUT', 60),
        'answer_ttl' => 1800,
    ],
];
