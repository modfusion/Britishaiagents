<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\Env;
use App\Core\Http;
use App\Core\Settings;

/**
 * Text generation through Anthropic (Claude), Google Gemini or any OpenAI-compatible API.
 * Configure in Admin > Integrations. Each provider keeps its own key, so you can switch back and forth.
 */
final class AI
{
    /** Models offered in the dropdowns. "free" marks models on Google's free tier (testing only: Google may use free-tier prompts). */
    public const PROVIDERS = [
        'anthropic' => ['name' => 'Anthropic (Claude)', 'main' => 'claude-sonnet-5-5', 'fast' => 'claude-haiku-5-5', 'models' => [
            'claude-opus-5-5' => 'Claude Opus 5.5 (most capable)', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (recommended)', 'claude-haiku-5-5' => 'Claude Haiku 5.5 (fast, low cost)',
        ]],
        'gemini' => ['name' => 'Google Gemini', 'main' => 'gemini-3.8-flash', 'fast' => 'gemini-3.5-flash-lite', 'base' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'free' => ['gemini-3.8-flash', 'gemini-3.5-flash-lite'], 'models' => [
            'gemini-3.8-flash' => 'Gemini 3.8 Flash (free tier available)', 'gemini-3.6-flash' => 'Gemini 3.6 Flash (free tier available)',
            'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite (free tier, lowest cost)', 'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite (free tier available)',
            'gemini-4-argon' => 'Gemini 4 Argon (paid only, most capable)',
        ]],
        'openai' => ['name' => 'OpenAI or compatible API', 'main' => 'gpt-5-mini', 'fast' => 'gpt-5-mini', 'base' => 'https://api.openai.com/v1', 'models' => [
            'gpt-5' => 'GPT-5', 'gpt-5-mini' => 'GPT-5 mini', 'gpt-5-nano' => 'GPT-5 nano (lowest cost)',
        ]],
    ];

    /** Settings typed in Integrations but not saved yet, used by the Test button. */
    private static ?array $config = null;

    /** Run $fn with these settings instead of the saved ones: provider, model, key, base. Blank key = saved key. */
    public static function withConfig(array $config, callable $fn): mixed
    {
        $prev = self::$config;
        self::$config = $config;
        try {
            return $fn();
        } finally {
            self::$config = $prev;
        }
    }

    public static function provider(): string
    {
        $p = self::$config['provider'] ?? Settings::get('ai_provider', 'anthropic');
        return isset(self::PROVIDERS[$p]) ? $p : 'anthropic';
    }

    /** The key for a provider (older installs kept one shared key). */
    public static function key(?string $provider = null): string
    {
        $provider ??= self::provider();
        if (self::$config && ($typed = trim((string) (self::$config['key'] ?? ''))) !== '' && $provider === self::provider()) {
            return $typed;
        }
        $k = Crypt::decrypt(Settings::get('ai_key_' . $provider));
        return $k !== '' ? $k : ($provider === self::provider() ? Crypt::decrypt(Settings::get('ai_api_key')) : '');
    }

    public static function configured(): bool
    {
        return self::key() !== '';
    }

    private static function baseUrl(): string
    {
        if (self::$config && trim((string) (self::$config['base'] ?? '')) !== '' && self::provider() === 'openai') {
            return rtrim((string) self::$config['base'], '/');
        }
        if (self::provider() === 'gemini') {
            return rtrim(Settings::get('ai_gemini_base', self::PROVIDERS['gemini']['base']), '/');
        }
        return rtrim(Settings::get('ai_base_url', 'https://api.openai.com/v1'), '/');
    }

    /** Which part of the system is calling (for the usage report), and an optional cheaper model. */
    private static string $feature = 'general';
    private static ?string $modelOverride = null;

    /**
     * Whose work this is: ['type' => customer|internal, 'id' => owner id, 'agent' => agent id].
     * Customer work is checked against the agent's switches and credits before each call, and its cost is added to their credits.
     */
    private static ?array $owner = null;

    public static function model(): string
    {
        return self::$modelOverride ?: (self::$config['model'] ?? null) ?: (Settings::get('ai_model') ?: self::PROVIDERS[self::provider()]['main']);
    }

    /** Owner context from any row with owner_type, owner_id and agent_id (a mailbox, brand, line, finder, chat or task). */
    public static function ownerOf(?array $row): ?array
    {
        if (!$row || !isset($row['owner_type'], $row['agent_id'])) {
            return null;
        }
        return ['type' => (string) $row['owner_type'], 'id' => (int) ($row['owner_id'] ?? 0), 'agent' => (int) $row['agent_id']];
    }

    /** Stop before calling the AI when this customer's agent is paused, stopped or out of credits. */
    private static function guard(): void
    {
        if (self::$owner && ($why = AgentControl::blocked(self::$owner['type'], self::$owner['id'], self::$owner['agent'])) !== null) {
            throw new AgentBlocked($why);
        }
    }

    /** The cheaper model used for background research and sorting. */
    public static function fastModel(): string
    {
        return Settings::get('ai_model_fast') ?: self::PROVIDERS[self::provider()]['fast'];
    }

    /**
     * Count the following AI calls under $feature in the usage report, for the owner of $ownerRow
     * (any row with owner_type, owner_id and agent_id). Without a row the calls belong to no one.
     */
    public static function label(string $feature, ?array $ownerRow = null): void
    {
        self::$feature = $feature;
        self::$owner = self::ownerOf($ownerRow);
    }

    /** Run $fn with AI calls counted under $feature (and $ownerRow's credits), optionally on the fast model. */
    public static function as(string $feature, callable $fn, bool $fast = false, ?array $ownerRow = null): mixed
    {
        [$prevF, $prevM, $prevO] = [self::$feature, self::$modelOverride, self::$owner];
        self::$feature = $feature;
        self::$owner = self::ownerOf($ownerRow);
        if ($fast) {
            self::$modelOverride = self::fastModel();
        }
        try {
            return $fn();
        } finally {
            [self::$feature, self::$modelOverride, self::$owner] = [$prevF, $prevM, $prevO];
        }
    }

    /** Price per million tokens [input, output] in US dollars, for the estimate (editable in Integrations). */
    public static function rates(string $model): array
    {
        $m = strtolower($model);
        $key = str_contains($m, 'haiku') ? 'haiku' : (str_contains($m, 'opus') ? 'opus' : 'sonnet');
        $defaults = ['haiku' => '1,5', 'sonnet' => '3,15', 'opus' => '5,25'];
        $v = array_map('floatval', explode(',', Settings::get('ai_rate_' . $key, $defaults[$key]) ?: $defaults[$key]));
        return [$v[0] ?? 3.0, $v[1] ?? 15.0];
    }

    public static function costOf(string $model, int $in, int $out, int $searches): float
    {
        [$ri, $ro] = self::rates($model);
        return $in / 1e6 * $ri + $out / 1e6 * $ro + $searches * (float) Settings::get('ai_rate_search', '0.01');
    }

    private static function track(array $json): void
    {
        $u = $json['usage'] ?? [];
        $in = (int) ($u['input_tokens'] ?? $u['prompt_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0);
        $out = (int) ($u['output_tokens'] ?? $u['completion_tokens'] ?? 0);
        $search = (int) ($u['server_tool_use']['web_search_requests'] ?? 0);
        try {
            $day = date('Y-m-d');
            $model = mb_substr(self::model(), 0, 60);
            $n = \App\Core\DB::run('UPDATE ai_usage SET calls = calls + 1, input_tokens = input_tokens + ?, output_tokens = output_tokens + ?, searches = searches + ? WHERE day = ? AND feature = ? AND model = ?',
                [$in, $out, $search, $day, self::$feature, $model]);
            if (!$n) {
                \App\Core\DB::insert('ai_usage', ['day' => $day, 'feature' => self::$feature, 'model' => $model, 'calls' => 1, 'input_tokens' => $in, 'output_tokens' => $out, 'searches' => $search]);
            }
        } catch (\Throwable) {
            // never let the usage report break the actual work
        }
        if (self::$owner) {
            try {
                AgentControl::record(self::$owner['type'], self::$owner['id'], self::$owner['agent'], self::costOf(self::model(), $in, $out, $search));
            } catch (\Throwable $e) {
                \App\Core\Log::error('AI credits: ' . $e->getMessage());
            }
        }
    }

    /** Estimated spend today (US dollars). */
    public static function spentToday(): float
    {
        $sum = 0.0;
        try {
            foreach (\App\Core\DB::select('SELECT model, input_tokens, output_tokens, searches FROM ai_usage WHERE day = ?', [date('Y-m-d')]) as $r) {
                $sum += self::costOf((string) $r['model'], (int) $r['input_tokens'], (int) $r['output_tokens'], (int) $r['searches']);
            }
        } catch (\Throwable) {
        }
        return $sum;
    }

    /** True when the daily budget for background work is used up (0 means no limit). */
    public static function overBudget(): bool
    {
        $budget = (float) Settings::get('ai_daily_budget', '3');
        return $budget > 0 && self::spentToday() >= $budget;
    }

    /** Retries when the AI service is busy or the network blips, with growing pauses. */
    public static function complete(string $system, string $prompt, int $maxTokens = 3000): string
    {
        $attempts = 0;
        while (true) {
            try {
                try {
                    return self::once($system, $prompt, $maxTokens);
                } catch (\RuntimeException $e) {
                    if (str_starts_with($e->getMessage(), 'Could not reach')) {
                        throw new AIRetryable($e->getMessage());
                    }
                    throw $e;
                }
            } catch (AIRetryable $e) {
                $wait = preg_match('/\[wait:(\d+)\]/', $e->getMessage(), $m) ? (int) $m[1] : 0;
                if (++$attempts >= 4 || $wait > 45) {
                    $why = trim((string) preg_replace('/\s*\[wait:\d+\]/', '', $e->getMessage()));
                    if (str_starts_with($why, 'Could not reach')) {
                        throw new \RuntimeException('The AI service could not be reached. Check the internet connection of the server and the AI settings in Admin > Integrations, then try again. (' . mb_substr($why, 0, 200) . ')');
                    }
                    if (!str_contains(strtolower($why), 'too many') && !str_contains(strtolower($why), 'rate') && !str_contains(strtolower($why), 'quota') && !str_contains(strtolower($why), 'resource')) {
                        throw new \RuntimeException('The AI service is busy or having a problem right now. Wait a minute and try again. (' . mb_substr($why, 0, 200) . ')');
                    }
                    throw new \RuntimeException('The AI provider is limiting requests right now (too many in a short time). Wait a minute and try again. If it keeps happening on a free key, use Gemini 3.5 Flash-Lite or switch on billing. (' . mb_substr($why, 0, 200) . ')');
                }
                sleep(max([3, 10, 25][$attempts - 1], min($wait, 45)));
            }
        }
    }

    private static function once(string $system, string $prompt, int $maxTokens): string
    {
        self::guard();
        $key = self::key();
        if ($key === '') {
            throw new \RuntimeException('Add an AI API key in Admin > Integrations to generate content.');
        }
        if (self::provider() === 'anthropic') {
            $base = rtrim(Env::get('ANTHROPIC_API_BASE', 'https://api.anthropic.com'), '/');
            $res = Http::request('POST', $base . '/v1/messages', [
                'x-api-key: ' . $key,
                'anthropic-version: 2023-06-01',
                'content-type: application/json',
            ], json_encode([
                'model' => self::model(),
                'max_tokens' => $maxTokens,
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $prompt]],
            ]), 120);
            self::check($res);
            self::track($res['json']);
            $text = '';
            foreach ($res['json']['content'] ?? [] as $block) {
                if (($block['type'] ?? '') === 'text') {
                    $text .= $block['text'];
                }
            }
            return trim($text);
        }

        $base = self::baseUrl();
        $res = Http::request('POST', $base . '/chat/completions', [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/json',
        ], json_encode([
            'model' => self::model(),
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]],
        ] + (self::provider() === 'gemini'
            ? ['max_tokens' => $maxTokens + 2000, 'reasoning_effort' => 'low'] // Gemini counts its thinking in the limit
            : ['max_completion_tokens' => $maxTokens])), 120);
        self::check($res);
        self::track($res['json']);
        return trim((string) ($res['json']['choices'][0]['message']['content'] ?? ''));
    }

    private static function check(array $res): void
    {
        $status = $res['status'];
        if ($status < 400) {
            return;
        }
        $j = $res['json'];
        if (is_array($j) && array_is_list($j) && isset($j[0])) {
            $j = $j[0]; // Gemini wraps its error in a list
        }
        if (!is_array($j) && is_string($res['body'] ?? null)) {
            $j = json_decode((string) preg_replace('/^[^\[{]*/', '', $res['body']), true);
            $j = is_array($j) && array_is_list($j) ? ($j[0] ?? []) : $j;
        }
        $err = is_array($j['error'] ?? null) ? $j['error'] : [];
        $msg = trim((string) ($err['message'] ?? ''));
        if ($status === 429) {
            $text = strtolower($msg . ' ' . json_encode($err['details'] ?? []));
            $model = self::model();
            if (str_contains($text, 'limit: 0') || str_contains($text, '"limit":0')) {
                throw new \RuntimeException("Your AI key has no free allowance for the model \"$model\". In Admin > Integrations choose Gemini 3.5 Flash-Lite (free), or switch on billing for this key in Google AI Studio.");
            }
            if (str_contains($text, 'perday') || str_contains($text, 'per day') || str_contains($text, 'requests per day') || str_contains($text, 'daily')) {
                throw new \RuntimeException("The AI key has used today's free allowance for \"$model\". It resets at 8am UK time (midnight in California). To keep going now, switch on billing in Google AI Studio or choose another model in Admin > Integrations.");
            }
            if (str_contains($text, 'credit') || str_contains($text, 'billing') || str_contains($text, 'insufficient_quota') || str_contains($text, 'exceeded your current quota')) {
                throw new \RuntimeException('The AI account has run out of credit or quota. Top up or switch on billing with your AI provider, then press Test AI in Admin > Integrations. (' . mb_substr($msg, 0, 160) . ')');
            }
            $wait = 0;
            foreach ((array) ($err['details'] ?? []) as $d) {
                if (isset($d['retryDelay'])) {
                    $wait = (int) ceil((float) $d['retryDelay']);
                }
            }
            throw new AIRetryable(($msg !== '' ? mb_substr($msg, 0, 200) : 'Too many requests per minute') . ($wait ? " [wait:$wait]" : ''));
        }
        if ($msg === '') {
            $msg = 'HTTP ' . $status;
        }
        if (in_array($status, [408, 409, 500, 502, 503, 504, 529], true)) {
            throw new AIRetryable($msg);
        }
        if ($status === 404 && str_contains(strtolower($msg), 'no longer available')) {
            throw new \RuntimeException('This model is no longer offered to new users: ' . mb_substr($msg, 0, 200) . ' Choose another model in Admin > Integrations.');
        }
        throw new \RuntimeException('AI request failed: ' . mb_substr($msg, 0, 300));
    }

    /** Whether research can search the live web (Claude's web search tool). */
    public static function canSearch(): bool
    {
        return self::provider() === 'anthropic' && Settings::get('ai_web_search', '1') === '1';
    }

    /**
     * Ask a question that may need the live web. Claude searches (up to $maxSearches times),
     * reads the results and answers. Returns [text, searches used]. Falls back to no search.
     */
    public static function research(string $system, string $prompt, int $maxSearches = 3, int $maxTokens = 3000): array
    {
        if (!self::canSearch()) {
            return [self::complete($system, $prompt, $maxTokens), 0];
        }
        self::guard();
        $key = self::key();
        $base = rtrim(Env::get('ANTHROPIC_API_BASE', 'https://api.anthropic.com'), '/');
        $messages = [['role' => 'user', 'content' => $prompt]];
        $text = '';
        $searches = 0;
        for ($turn = 0; $turn < 3; $turn++) {
            $attempts = 0;
            while (true) {
                $res = Http::request('POST', $base . '/v1/messages', ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'], json_encode([
                    'model' => self::model(),
                    'max_tokens' => $maxTokens,
                    'system' => $system,
                    'messages' => $messages,
                    'tools' => [['type' => Settings::get('ai_search_tool', 'web_search_20250305'), 'name' => 'web_search', 'max_uses' => $maxSearches,
                        'user_location' => ['type' => 'approximate', 'country' => 'GB', 'timezone' => 'Europe/London']]],
                ]), 180);
                try {
                    self::check($res);
                    break;
                } catch (AIRetryable $e) {
                    if (++$attempts >= 3) {
                        throw new \RuntimeException('The AI service is busy right now. Try again in a few minutes.');
                    }
                    sleep([3, 10][$attempts - 1]);
                }
            }
            self::track($res['json']);
            $content = $res['json']['content'] ?? [];
            foreach ($content as $block) {
                if (($block['type'] ?? '') === 'text') {
                    $text .= $block['text'];
                }
            }
            $searches += (int) ($res['json']['usage']['server_tool_use']['web_search_requests'] ?? 0);
            if (($res['json']['stop_reason'] ?? '') !== 'pause_turn') {
                break;
            }
            // Long research: hand the partial turn back so Claude can carry on.
            $messages = [['role' => 'user', 'content' => $prompt], ['role' => 'assistant', 'content' => $content]];
            $text = '';
        }
        return [trim($text), $searches];
    }

    /** Pull the JSON object out of an answer that may have text around it. */
    public static function extractJson(string $text): array
    {
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text);
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return [];
        }
        $data = json_decode(substr($text, $start, $end - $start + 1), true);
        return is_array($data) ? $data : [];
    }

    /**
     * Ask for JSON and decode it, tolerating code fences or text around it.
     * If the answer cannot be read (usually because it was cut off at the length limit),
     * keep the complete items of a cut-off list, or ask once more with twice the room.
     */
    public static function json(string $system, string $prompt, int $maxTokens = 4000): array
    {
        $system .= "\n\nRespond with valid JSON only, no commentary and no code fences. Escape any double quotes inside text values.";
        $text = '';
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $text = self::complete($system, $prompt, $maxTokens * ($attempt + 1));
            $data = self::parseJson($text);
            if ($data !== null) {
                return $data;
            }
        }
        $salvaged = self::salvageList($text);
        if ($salvaged) {
            return $salvaged;
        }
        \App\Core\Log::error('AI JSON could not be read (' . strlen($text) . ' characters): ' . mb_substr($text, 0, 300) . ' ... ' . mb_substr($text, -200));
        throw new \RuntimeException('The AI response could not be read. Try again.');
    }

    private static function parseJson(string $text): ?array
    {
        $text = (string) preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text);
        $text = substr($text, strcspn($text, '[{'));
        $data = json_decode($text, true);
        if (!is_array($data)) {
            $end = max(strrpos($text, ']') ?: 0, strrpos($text, '}') ?: 0);
            $data = json_decode(substr($text, 0, $end + 1), true);
        }
        return is_array($data) && $data !== [] ? $data : null;
    }

    /** From a list that was cut off part-way, keep the items that arrived whole. */
    private static function salvageList(string $text): array
    {
        $text = (string) preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text);
        $text = substr($text, strcspn($text, '[{'));
        if (str_starts_with($text, '{') && preg_match('/^\{\s*"[^"]+"\s*:\s*\[/', $text, $m)) {
            $text = substr($text, strlen($m[0]) - 1); // {"posts": [ ... → [ ...
        }
        if (!str_starts_with($text, '[')) {
            return [];
        }
        $pos = strlen($text);
        for ($tries = 0; $tries < 40 && ($pos = strrpos(substr($text, 0, $pos), '}')) !== false; $tries++) {
            $data = json_decode(substr($text, 0, $pos + 1) . ']', true);
            if (is_array($data) && $data !== []) {
                return $data;
            }
        }
        return [];
    }
}
