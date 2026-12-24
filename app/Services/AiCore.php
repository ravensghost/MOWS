<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Configuration;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Central multi-provider AI gateway supporting local (LM Studio / Ollama) and cloud
 * (Gemini, OpenAI, Anthropic) backends, database prompt caching, and R-S-V policy gating.
 */
class AiCore
{
    /**
     * Return the active AI mode ('cloud', 'local', or 'off').
     */
    public function getMode(): string
    {
        $mode = Configuration::where('configuration_token', 'ai_mode')
            ->value('configuration_payload') ?? 'off';

        $normalised = strtolower(trim((string) $mode));

        return in_array($normalised, ['off', 'local', 'cloud'], true) ? $normalised : 'off';
    }

    /**
     * Determine whether AI generation is currently enabled.
     */
    public function isEnabled(): bool
    {
        return $this->getMode() !== 'off';
    }

    /**
     * Parse the site's active R-S-V AI Policy Rating into integer pillar levels (0..3).
     *
     * @return array{R: int, S: int, V: int}
     */
    public function getRsvLevels(): array
    {
        $raw = function_exists('rsv_rating')
            ? rsv_rating()
            : (string) (Configuration::where('configuration_token', 'ai_policy_rating')->value('configuration_payload') ?? '0-0-0');

        if (preg_match('/^(\d+)-(\d+)-(\d+)$/', trim($raw), $matches)) {
            return [
                'R' => max(0, min(3, (int) $matches[1])),
                'S' => max(0, min(3, (int) $matches[2])),
                'V' => max(0, min(3, (int) $matches[3])),
            ];
        }

        return ['R' => 0, 'S' => 0, 'V' => 0];
    }

    /**
     * Return all registered AI tool toggles with their modality and R-S-V pillar requirements.
     *
     * @return array<string, array{
     *     token: string,
     *     modality: string,
     *     rsv_pillar: 'R'|'S'|'V',
     *     min_rsv_tier: int,
     *     default: string,
     *     label: string,
     *     hint: string
     * }>
     */
    public function getRegisteredAiTools(): array
    {
        $tools = [
            'ai_tool_proofread_enabled' => [
                'token' => 'ai_tool_proofread_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'R',
                'min_rsv_tier' => 1,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_Proofread', 'Folio Lore-Aware Proofreader')
                    : 'Folio Lore-Aware Proofreader',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_Proofread', 'Requires R1+ (Roleplay). Assists with spelling and grammar in the Folio editor without generating prose.')
                    : 'Requires R1+ (Roleplay). Assists with spelling and grammar in the Folio editor without generating prose.',
            ],
            'ai_tool_npc_dialogue_enabled' => [
                'token' => 'ai_tool_npc_dialogue_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'R',
                'min_rsv_tier' => 2,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_NpcDialogue', 'In-Character NPC Dialogue & Action Snippets')
                    : 'In-Character NPC Dialogue & Action Snippets',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_NpcDialogue', 'Requires R2+ (Roleplay). Generates in-character NPC prose snippets for human review.')
                    : 'Requires R2+ (Roleplay). Generates in-character NPC prose snippets for human review.',
            ],
            'ai_tool_conlang_translate_enabled' => [
                'token' => 'ai_tool_conlang_translate_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'R',
                'min_rsv_tier' => 2,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_ConlangTranslate', 'AI Conlang & Dialect Translation (Falls Back to Offline Cypher)')
                    : 'AI Conlang & Dialect Translation (Falls Back to Offline Cypher)',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_ConlangTranslate', 'Requires R2+ (Roleplay). Uses AI for inline conlang translation; uses the deterministic offline cypher when off or locked.')
                    : 'Requires R2+ (Roleplay). Uses AI for inline conlang translation; uses the deterministic offline cypher when off or locked.',
            ],
            'ai_tool_volume_summary_enabled' => [
                'token' => 'ai_tool_volume_summary_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'S',
                'min_rsv_tier' => 1,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_VolumeSummary', 'Volume Review Citation Summariser')
                    : 'Volume Review Citation Summariser',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_VolumeSummary', 'Requires S1+ (Support). Summarises completed Volumes into concise Chronological Register citations.')
                    : 'Requires S1+ (Support). Summarises completed Volumes into concise Chronological Register citations.',
            ],
            'ai_tool_attribution_check_enabled' => [
                'token' => 'ai_tool_attribution_check_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'S',
                'min_rsv_tier' => 1,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_AttributionCheck', 'Portrait Attribution AI Lookup Fallback')
                    : 'Portrait Attribution AI Lookup Fallback',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_AttributionCheck', 'Requires S1+ (Support). Attempts to identify uncredited portrait sources after EXIF inspection.')
                    : 'Requires S1+ (Support). Attempts to identify uncredited portrait sources after EXIF inspection.',
            ],
            'ai_tool_lore_seeder_enabled' => [
                'token' => 'ai_tool_lore_seeder_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'S',
                'min_rsv_tier' => 2,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_LoreSeeder', 'Lore Ingestion, Codex Seeder & MSD Auto-Plotter')
                    : 'Lore Ingestion, Codex Seeder & MSD Auto-Plotter',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_LoreSeeder', 'Requires S2+ (Support). Generates Encyclopedia Codex articles, Division/Insignia synopses, and schematic pins.')
                    : 'Requires S2+ (Support). Generates Encyclopedia Codex articles, Division/Insignia synopses, and schematic pins.',
            ],
            'ai_tool_gm_tasking_enabled' => [
                'token' => 'ai_tool_gm_tasking_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'S',
                'min_rsv_tier' => 2,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_GmTasking', 'GM Plot-Hook & Mission Tasking Generator')
                    : 'GM Plot-Hook & Mission Tasking Generator',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_GmTasking', 'Requires S2+ (Support). Drafts operational briefs, logistics clauses, and story arc milestones.')
                    : 'Requires S2+ (Support). Drafts operational briefs, logistics clauses, and story arc milestones.',
            ],
            'ai_tool_lexicon_translate_enabled' => [
                'token' => 'ai_tool_lexicon_translate_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'S',
                'min_rsv_tier' => 2,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_LexiconTranslate', 'AI UI Lexicon Language Pack Translator')
                    : 'AI UI Lexicon Language Pack Translator',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_LexiconTranslate', 'Requires S2+ (Support). Auto-translates interface lexicon dictionaries into new locales.')
                    : 'Requires S2+ (Support). Auto-translates interface lexicon dictionaries into new locales.',
            ],
            'ai_tool_smart_canvas_enabled' => [
                'token' => 'ai_tool_smart_canvas_enabled',
                'modality' => 'text',
                'rsv_pillar' => 'V',
                'min_rsv_tier' => 1,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_SmartCanvas', 'Smart Canvas Assist & POV Stage Blocking (Tier 3)')
                    : 'Smart Canvas Assist & POV Stage Blocking (Tier 3)',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_SmartCanvas', 'Requires V1+ (Visuals). Calculates HTML5 canvas lighting/anchoring and POV cast blocking for human-made layers.')
                    : 'Requires V1+ (Visuals). Calculates HTML5 canvas lighting/anchoring and POV cast blocking for human-made layers.',
            ],
            'ai_tool_portrait_forge_enabled' => [
                'token' => 'ai_tool_portrait_forge_enabled',
                'modality' => 'image',
                'rsv_pillar' => 'V',
                'min_rsv_tier' => 2,
                'default' => '1',
                'label' => function_exists('lexicon')
                    ? lexicon('label_AiTool_PortraitForge', 'Direct AI Portrait & Visual Asset Synthesis (Tiers 1–2)')
                    : 'Direct AI Portrait & Visual Asset Synthesis (Tiers 1–2)',
                'hint' => function_exists('lexicon')
                    ? lexicon('hint_AiTool_PortraitForge', 'Requires V2+ (Visuals). Enables direct AI image synthesis; falls back to Tier 3/4 canvas modes when locked or off.')
                    : 'Requires V2+ (Visuals). Enables direct AI image synthesis; falls back to Tier 3/4 canvas modes when locked or off.',
            ],
        ];

        // [FUTURE: 7.11 | PackBridgeService] Merge AiToolToggleProvider tools registered by active Feature Packs here.

        return $tools;
    }

    /**
     * Check whether the site's current R-S-V rating permits a registered AI tool.
     */
    public function isToolCapableByRsv(string $toolToken): bool
    {
        $tools = $this->getRegisteredAiTools();
        if (! isset($tools[$toolToken])) {
            return false;
        }

        $tool = $tools[$toolToken];
        $rsv = $this->getRsvLevels();
        $pillar = $tool['rsv_pillar'];

        return ($rsv[$pillar] ?? 0) >= (int) $tool['min_rsv_tier'];
    }

    /**
     * Enforce the 3-part AI tool gate:
     * 1. AI engine is active (ai_mode !== 'off')
     * 2. Site R-S-V pillar meets or exceeds the tool's minimum tier
     * 3. Individual tool toggle is enabled in Global Configurations
     */
    public function isToolEnabled(string $toolToken): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        $tools = $this->getRegisteredAiTools();
        if (! isset($tools[$toolToken])) {
            return false;
        }

        if (! $this->isToolCapableByRsv($toolToken)) {
            return false;
        }

        $rawValue = Configuration::where('configuration_token', $toolToken)
            ->value('configuration_payload');

        $effective = $rawValue !== null ? (string) $rawValue : (string) $tools[$toolToken]['default'];

        return in_array(strtolower(trim($effective)), ['1', 'true', 'yes', 'enabled', 'on'], true);
    }

    /**
     * Generate text content using the configured AI provider with database prompt caching.
     *
     * @param  array<string, mixed>  $options
     */
    public function generate(string $prompt, array $options = []): string
    {
        $aiMode = $this->getMode();

        if ($aiMode === 'off') {
            if (array_key_exists('fallback', $options)) {
                return (string) $options['fallback'];
            }

            throw new Exception('AI generation is currently disabled (ai_mode is set to off).');
        }

        $gameSetting = Configuration::where('configuration_token', 'game_setting')
            ->value('configuration_payload') ?? 'Sci-Fi Frontier Station';
        $loreContext = Configuration::where('configuration_token', 'lore_context')
            ->value('configuration_payload') ?? 'Late 24th Century, Deep Space exploratory and diplomatic hub.';
        $lsvPolicy = $this->resolveLsvSafetyDirective();

        $systemContext = "Setting: {$gameSetting}\nLore Context: {$loreContext}\n{$lsvPolicy}\n\n";
        $fullPrompt = $systemContext.$prompt;

        $cacheKey = 'ai_prompt_'.md5($aiMode.'_'.$fullPrompt.(($options['response_json'] ?? false) ? '_json' : ''));

        return Cache::store('agent_prompt_cache')->remember($cacheKey, 86400, function () use ($aiMode, $fullPrompt, $options): string {
            if ($aiMode === 'local') {
                return $this->callLocal($fullPrompt, $options);
            }

            $provider = Configuration::where('configuration_token', 'ai_provider')
                ->value('configuration_payload') ?? 'gemini';
            $model = Configuration::where('configuration_token', 'ai_model')
                ->value('configuration_payload') ?? 'gemini-1.5-pro';
            $apiSecret = Configuration::where('configuration_token', 'ai_api_key')
                ->value('configuration_payload');

            if (empty($apiSecret)) {
                throw new Exception('Cloud AI API token is missing. Please configure it in Global Configurations.');
            }

            return match (strtolower((string) $provider)) {
                'openai' => $this->callOpenAi($fullPrompt, (string) $model, (string) $apiSecret, $options),
                'anthropic' => $this->callAnthropic($fullPrompt, (string) $model, (string) $apiSecret, $options),
                default => $this->callGemini($fullPrompt, (string) $model, (string) $apiSecret, $options),
            };
        });
    }

    /**
     * Request a structured JSON response and decode it cleanly into an associative array.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function generateJson(string $prompt, array $options = []): array
    {
        $options['response_json'] = true;
        $rawResponse = $this->generate($prompt, $options);

        return $this->cleanAndDecodeJson($rawResponse);
    }

    /**
     * Strip accidental Markdown code fences and decode JSON string into an array.
     *
     * @return array<string, mixed>
     */
    public function cleanAndDecodeJson(string $jsonString): array
    {
        $cleanJson = preg_replace('/```json\s*(.*?)\s*```/is', '$1', $jsonString);
        $cleanJson = preg_replace('/```\s*(.*?)\s*```/is', '$1', (string) $cleanJson);
        $decoded = json_decode(trim((string) $cleanJson), true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            throw new Exception('Failed to parse AI response into JSON: '.json_last_error_msg());
        }

        return $decoded;
    }

    /**
     * Build the Language-Sex-Violence (L-S-V) narrative maturity boundary directive for prompts.
     */
    protected function resolveLsvSafetyDirective(): string
    {
        try {
            $rating = function_exists('lsv_rating')
                ? lsv_rating()
                : (function_exists('ai_rating') ? ai_rating() : '2-1-2');

            return "Content Rating Policy (Language-Sex-Violence): {$rating}. Respect these narrative boundaries.";
        } catch (Throwable) {
            return 'Content Rating Policy: Respect platform narrative boundaries.';
        }
    }

    /**
     * Dispatch a chat completion request to a local OpenAI-compatible server (LM Studio or Ollama).
     *
     * @param  array<string, mixed>  $options
     */
    protected function callLocal(string $prompt, array $options): string
    {
        $driver = strtolower(trim((string) (
            Configuration::where('configuration_token', 'ai_local_driver')->value('configuration_payload') ?? 'lm_studio'
        )));

        $defaultEndpoint = match ($driver) {
            'ollama' => 'http://127.0.0.1:11434/v1',
            default => 'http://127.0.0.1:1234/v1',
        };

        $rawEndpoint = trim((string) (
            Configuration::where('configuration_token', 'ai_local_endpoint')->value('configuration_payload') ?? ''
        ));
        $endpoint = $rawEndpoint !== '' ? $rawEndpoint : $defaultEndpoint;

        $model = Configuration::where('configuration_token', 'ai_local_model')
            ->value('configuration_payload') ?? 'llama-3-8b-instruct';
        $apiSecret = Configuration::where('configuration_token', 'ai_local_api_key')
            ->value('configuration_payload') ?? '';

        $request = Http::timeout(25);
        if (! empty($apiSecret)) {
            $request = $request->withToken((string) $apiSecret);
        }

        $payload = [
            'model' => $model,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You are an advanced creative writing and administrative co-pilot for a roleplay platform. Enforce British English (UK) spelling conventions.',
                ],
                [
                    'role' => 'user',
                    'content' => $prompt,
                ],
            ],
            'temperature' => $options['temperature'] ?? 0.7,
            'max_tokens' => $options['max_tokens'] ?? 1024,
        ];

        if (! empty($options['response_json'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $response = $request->post(rtrim((string) $endpoint, '/').'/chat/completions', $payload);

        if ($response->failed()) {
            throw new Exception('Local AI request failed: '.$response->body());
        }

        return (string) ($response->json('choices.0.message.content') ?? '');
    }

    /**
     * Dispatch a chat completion request to the OpenAI API.
     *
     * @param  array<string, mixed>  $options
     */
    protected function callOpenAi(string $prompt, string $model, string $apiSecret, array $options): string
    {
        $payload = [
            'model' => $model,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You are an advanced creative writing and administrative co-pilot for a roleplay platform. Enforce British English (UK) spelling conventions.',
                ],
                [
                    'role' => 'user',
                    'content' => $prompt,
                ],
            ],
            'temperature' => $options['temperature'] ?? 0.7,
            'max_tokens' => $options['max_tokens'] ?? 1024,
        ];

        if (! empty($options['response_json'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $response = Http::timeout(30)
            ->withToken($apiSecret)
            ->post('https://api.openai.com/v1/chat/completions', $payload);

        if ($response->failed()) {
            throw new Exception('OpenAI API request failed: '.$response->body());
        }

        return (string) ($response->json('choices.0.message.content') ?? '');
    }

    /**
     * Dispatch a message generation request to the Anthropic API.
     *
     * @param  array<string, mixed>  $options
     */
    protected function callAnthropic(string $prompt, string $model, string $apiSecret, array $options): string
    {
        $response = Http::timeout(30)
            ->withHeaders([
                'x-api-key' => $apiSecret,
                'anthropic-version' => '2023-06-01',
                'content-type' => 'application/json',
            ])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $model,
                'max_tokens' => $options['max_tokens'] ?? 1024,
                'system' => 'You are an advanced creative writing and administrative co-pilot for a roleplay platform. Enforce British English (UK) spelling conventions.',
                'messages' => [
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

        if ($response->failed()) {
            throw new Exception('Anthropic API request failed: '.$response->body());
        }

        return (string) ($response->json('content.0.text') ?? '');
    }

    /**
     * Dispatch a content generation request to the Google Gemini API.
     *
     * @param  array<string, mixed>  $options
     */
    protected function callGemini(string $prompt, string $model, string $apiSecret, array $options): string
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiSecret}";

        $generationConfig = [
            'temperature' => $options['temperature'] ?? 0.7,
            'maxOutputTokens' => $options['max_tokens'] ?? 1024,
        ];

        if (! empty($options['response_json'])) {
            $generationConfig['responseMimeType'] = 'application/json';
        }

        $response = Http::timeout(30)->post($url, [
            'systemInstruction' => [
                'parts' => [
                    ['text' => 'You are an advanced creative writing and administrative co-pilot for a roleplay platform. Enforce British English (UK) spelling conventions.'],
                ],
            ],
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt],
                    ],
                ],
            ],
            'generationConfig' => $generationConfig,
        ]);

        if ($response->failed()) {
            throw new Exception('Gemini API request failed: '.$response->body());
        }

        return (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
    }
}
