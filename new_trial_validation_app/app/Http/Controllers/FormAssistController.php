<?php

namespace App\Http\Controllers;

use App\Services\Ai\TextFidelity;
use App\Services\Ai\TextPolisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** AI help while filling in a form. Works on the text in the request only: reads and stores nothing. */
class FormAssistController extends Controller
{
    /** @see TextFidelity for what makes a suggestion unacceptable */
    public function polish(Request $request, TextPolisher $polisher): JsonResponse
    {
        abort_unless(TextPolisher::enabled(), 404);

        $data = $request->validate([
            'text' => ['required', 'string', 'min:3', 'max:'.TextPolisher::MAX_CHARS],
            'field' => ['nullable', 'string', 'max:80'],
        ]);

        $field = trim((string) preg_replace('/[^\p{L}\p{N} ]+/u', ' ', (string) ($data['field'] ?? '')));
        $result = $polisher->polish($data['text'], $field === '' ? 'Catatan' : $field);

        return response()->json($result['ok'] ? $result : ['ok' => false, 'error' => __('assist.'.$result['code'])]);
    }
}
