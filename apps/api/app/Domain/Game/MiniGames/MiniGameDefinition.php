<?php

namespace App\Domain\Game\MiniGames;

/**
 * One playable mini-game. The server generates every board (so objectives are never chosen by the client)
 * and decides whether submitted evidence meets them. Definitions are pure: no database access.
 */
interface MiniGameDefinition
{
    /**
     * @return array{config: array, secret: array} `config` goes to the browser; `secret` stays on the server.
     */
    public function generate(int $grade): array;

    /** Laravel validation rules for the `evidence` payload. */
    public function evidenceRules(): array;

    /** Null when the evidence completes the objectives, otherwise a short reason. */
    public function validate(array $config, array $secret, array $evidence): ?string;
}
