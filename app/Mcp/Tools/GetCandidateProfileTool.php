<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/** Предоставить агенту профиль только того пользователя, который разрешил доступ. */
class GetCandidateProfileTool extends Tool
{
    protected string $name = 'get_candidate_profile';

    protected string $description = 'Read the OAuth-authenticated candidate profile, resume text and vacancy preferences. Use only the real experience provided. If profile is missing, ask the user to configure it before searching.';

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user('api');

        if (!$user instanceof User) {
            return Response::error('OAuth authentication is required.');
        }

        return Response::structured([
            'user_id' => $user->id,
            'name' => $user->name,
            'profile' => $user->profile,
            'resume_text' => $user->resume_text,
            'minimum_match_score' => $user->minimum_match_score,
            'include_unknown_eligibility' => $user->include_unknown_eligibility,
            'telegram_connected' => filled($user->telegram_chat_id),
            'is_subscribed' => $user->is_subscribed,
        ]);
    }

    /** @return array<string, bool> */
    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
    }
}
