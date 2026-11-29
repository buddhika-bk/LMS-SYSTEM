<?php

namespace App\Http\Controllers\Game;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Report §21: record mini-game crashes and asset-load failures from the browser so they appear in the
 * server logs (and any log-based monitoring). Stores no free text beyond a short, truncated message.
 */
class ClientErrorController
{
    public function store(Request $request): array
    {
        $data = $request->validate([
            'kind' => 'required|in:canvas_load,scene_error,asset_load,api_error',
            'scene' => 'nullable|string|max:40|regex:/^[a-z_]+$/',
            'message' => 'nullable|string|max:300',
        ]);
        Log::warning('game.client_error', [
            'kind' => $data['kind'], 'scene' => $data['scene'] ?? null,
            'message' => isset($data['message']) ? mb_substr($data['message'], 0, 300) : null,
            'user_id' => $request->user()->id, 'institution_id' => $request->user()->institution_id,
            'request_id' => $request->attributes->get('requestId'),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 160),
        ]);

        return ['recorded' => true];
    }
}
