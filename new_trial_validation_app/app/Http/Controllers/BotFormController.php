<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bot\BotFormRequest;
use App\Models\User;
use App\Services\Ai\Bot\Forms\BotFormEngine;
use Illuminate\Http\JsonResponse;

/** Filling in a form by chat; see BotFormEngine. */
class BotFormController extends Controller
{
    public function __invoke(BotFormRequest $request, BotFormEngine $engine): JsonResponse
    {
        abort_unless($engine->enabled(), 404);

        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        return response()->json($data['action'] === 'start'
            ? $engine->start($user, $data['form'])
            : $engine->step($user, $data['token'], $data['action'], (string) ($data['value'] ?? ''), $data['field'] ?? null));
    }
}
