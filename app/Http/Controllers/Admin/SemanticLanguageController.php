<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Configuration;
use App\Models\LexiconCodex;
use App\Models\UserAttribute;
use App\Services\AiTranslationService;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Manages semantic UI language packs in `lexicon_codex` with safe `gb`
 * fallback guarantees, clear confirmations, and audit trail logging.
 */
class SemanticLanguageController extends Controller
{
    private function authoriseLexiconAccess(): void
    {
        $this->authoriseAccess(
            ['manage_lexicon_codex', 'manage_lexicon', 'access_admin', 'access-admin'],
            'msg_Lexicon_Unauthorised',
            'Unauthorised access to Lexicon Codex Manager.'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->authoriseLexiconAccess();

        $request->validate([
            'lang_type' => 'required|in:common,custom',
            'common_lang_code' => 'required_if:lang_type,common|nullable|string|max:5',
            'custom_lang_code' => 'required_if:lang_type,custom|nullable|string|max:10',
            'custom_lang_name' => 'nullable|string|max:255',
        ]);

        $locale = strtolower(trim((string) ($request->input('lang_type') === 'common'
            ? $request->input('common_lang_code')
            : $request->input('custom_lang_code'))));

        $model = ['locale' => $locale];

        if ($request->input('lang_type') === 'custom' && $request->filled('custom_lang_name')) {
            $model = Configuration::updateOrCreate(
                ['configuration_token' => 'lexicon_label_' . $locale],
                ['configuration_payload' => trim((string) $request->input('custom_lang_name'))]
            );
            $this->forgetCaches('global_settings');
        }

        if ($request->input('lang_type') === 'common') {
            $baseEntries = LexiconCodex::pluck('translation_payloads', 'semantic_token')
                ->map(fn ($t) => $t['gb'] ?? '')
                ->toArray();

            try {
                // Resolve via Laravel container so AiCore is injected automatically
                $aiService = app(AiTranslationService::class);
                $translatedEntries = $aiService->translate($baseEntries, $locale);

                DB::transaction(function () use ($translatedEntries, $locale): void {
                    foreach ($translatedEntries as $semanticToken => $translatedString) {
                        $entry = LexiconCodex::where('semantic_token', $semanticToken)->first();
                        if ($entry) {
                            $payloads = $entry->translation_payloads ?? [];
                            $payloads[$locale] = $translatedString;
                            $entry->update(['translation_payloads' => $payloads]);
                        }
                    }
                });
            } catch (\Throwable $e) {
                $errorMsg = 'AI Translation Failed: ' . $e->getMessage();

                return $this->jsonError(
                    lexicon('msg_Lexicon_AiFailed', $errorMsg),
                    500
                );
            }
        } else {
            LexiconCodex::chunk(100, function ($entries) use ($locale): void {
                foreach ($entries as $entry) {
                    $payloads = $entry->translation_payloads ?? [];
                    if (! isset($payloads[$locale])) {
                        $payloads[$locale] = '';
                        $entry->update(['translation_payloads' => $payloads]);
                    }
                }
            });
        }

        $this->forgetCaches('lexicon_codex');
        $defaultMsg = "Language module [{$locale}] initialised successfully.";

        return $this->jsonSuccess(
            lexicon('msg_Lexicon_LangInitialised', $defaultMsg),
            $model
        );
    }

    public function update(Request $request): JsonResponse
    {
        $this->authoriseLexiconAccess();

        $validated = $request->validate([
            'lang_code' => 'required|string',
            'lang_label' => 'required|string|max:255',
        ]);

        $model = Configuration::updateOrCreate(
            ['configuration_token' => 'lexicon_label_' . strtolower(trim((string) $validated['lang_code']))],
            ['configuration_payload' => $validated['lang_label']]
        );

        $this->forgetCaches('global_settings');

        return $this->jsonSuccess(
            lexicon('msg_Lexicon_LangUpdated', 'Language display name updated.'),
            $model
        );
    }

    public function destroy(string $code, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseLexiconAccess();

        $code = strtolower(trim($code));

        if ($code === 'gb') {
            return $this->jsonError(
                lexicon('msg_Lexicon_CannotDeleteCore', 'The core British English language pack cannot be deleted.'),
                422
            );
        }

        // Enforce safe fallback to self-healing 'gb' for both global setting and per-user preferences
        $globalSetting = Configuration::where('configuration_token', 'global_lexicon_setting')->first();
        if ($globalSetting && strtolower(trim((string) $globalSetting->configuration_payload)) === $code) {
            $globalSetting->update(['configuration_payload' => 'gb']);
            $this->forgetCaches('global_lexicon_setting');
        }

        UserAttribute::where('attribute_key', 'lexicon_version')
            ->whereRaw('LOWER(attribute_value) = ?', [$code])
            ->update(['attribute_value' => 'gb']);

        LexiconCodex::chunk(100, function ($entries) use ($code): void {
            foreach ($entries as $entry) {
                $payloads = $entry->translation_payloads ?? [];
                if (array_key_exists($code, $payloads)) {
                    unset($payloads[$code]);
                    $entry->update(['translation_payloads' => $payloads]);
                }
            }
        });

        Configuration::where('configuration_token', 'lexicon_label_' . $code)->delete();
        $this->forgetCaches(['global_lexicon_setting', 'global_settings', 'lexicon_codex']);

        $auditLogService->record(
            auth()->user(),
            'lexicon.language_deleted',
            null,
            "Deleted custom lexicon language pack '{$code}' and reverted affected preferences to 'gb'."
        );

        return $this->jsonSuccess(
            lexicon('msg_Lexicon_LanguageDeleted', 'Language pack deleted successfully and fallback preferences reverted to British English (gb).'),
            ['locale' => $code, 'fallback_locale' => 'gb']
        );
    }

    public function clear(Request $request, string $code, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseLexiconAccess();

        $code = strtolower(trim($code));

        if ($code !== 'gb' && ! $request->boolean('confirmed', false)) {
            return $this->jsonError(
                lexicon(
                    'msg_Lexicon_ClearConfirmationRequired',
                    'Please confirm before clearing non-gb translations so custom language entries are not lost accidentally.'
                ),
                422,
                ['requires_confirmation' => true, 'locale' => $code]
            );
        }

        if ($code === 'gb') {
            // Reset only the 'gb' payload so built-in fallbacks self-heal without wiping other languages
            LexiconCodex::chunk(100, function ($entries): void {
                foreach ($entries as $entry) {
                    $payloads = $entry->translation_payloads ?? [];
                    if (array_key_exists('gb', $payloads)) {
                        unset($payloads['gb']);
                        $entry->update(['translation_payloads' => $payloads]);
                    }
                }
            });
        } else {
            LexiconCodex::chunk(100, function ($entries) use ($code): void {
                foreach ($entries as $entry) {
                    $payloads = $entry->translation_payloads ?? [];
                    if (array_key_exists($code, $payloads)) {
                        unset($payloads[$code]);
                        if (empty($payloads)) {
                            $entry->delete();
                        } else {
                            $entry->update(['translation_payloads' => $payloads]);
                        }
                    }
                }
            });
        }

        $this->forgetCaches('lexicon_codex');

        $auditLogService->record(
            $request->user(),
            'lexicon.language_cleared',
            null,
            "Cleared lexicon translation entries for locale '{$code}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_Lexicon_LanguageCleared', 'Language entries cleared successfully.'),
            ['locale' => $code]
        );
    }

    public function export(string $locale = 'gb'): StreamedResponse
    {
        $this->authoriseLexiconAccess();

        $locale = strtolower(trim($locale));

        $entries = LexiconCodex::all()->mapWithKeys(function (LexiconCodex $entry) use ($locale): array {
            $payloads = $entry->translation_payloads ?? [];
            $value = $payloads[$locale] ?? ($payloads['gb'] ?? '');

            return [$entry->semantic_token => $value];
        })->toArray();

        $langName = ($locale === 'gb')
            ? 'English'
            : (Configuration::where('configuration_token', 'lexicon_label_' . $locale)->value('configuration_payload') ?? strtoupper($locale));

        $exportData = array_merge([
            '_lang' => $locale,
            '_lang_name' => $langName,
        ], $entries);

        $filename = 'lexicon_export_' . $locale . '_' . now()->format('Y-m-d') . '.json';

        return response()->streamDownload(function () use ($exportData): void {
            echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $filename, [
            'Content-Type' => 'application/json',
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $this->authoriseLexiconAccess();

        try {
            $request->validate([
                'import_file' => 'required|file|mimes:json,txt|max:10240',
                'import_lang_code' => 'nullable|string|max:10',
            ]);

            $file = $request->file('import_file');
            $fileContent = file_get_contents((string) $file->getRealPath());
            $importedData = json_decode((string) $fileContent, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                $parseErrMsg = 'JSON Parse Error: ' . json_last_error_msg();

                return $this->jsonError(
                    lexicon('msg_Lexicon_JsonParseError', $parseErrMsg),
                    422
                );
            }

            if (! is_array($importedData)) {
                return $this->jsonError(
                    lexicon('msg_Lexicon_InvalidJsonStructure', 'Invalid JSON structure.'),
                    422
                );
            }

            $langCode = null;
            $langName = null;

            if (isset($importedData['_lang'])) {
                $langCode = strtolower(trim((string) $importedData['_lang']));
                unset($importedData['_lang']);
            }
            if (isset($importedData['_lang_name'])) {
                $langName = trim((string) $importedData['_lang_name']);
                unset($importedData['_lang_name']);
            }

            if (empty($langCode)) {
                $langCode = strtolower(trim((string) $request->input('import_lang_code')));
            }

            if (empty($langCode)) {
                return $this->jsonError(
                    lexicon('msg_Lexicon_TargetLangMissing', 'Target language could not be determined.'),
                    422
                );
            }

            $mergedCount = 0;
            $createdCount = 0;

            DB::transaction(function () use ($importedData, $langCode, &$mergedCount, &$createdCount): void {
                foreach ($importedData as $semanticToken => $incomingTranslation) {
                    if (empty($semanticToken) || ! is_string($incomingTranslation)) {
                        continue;
                    }

                    [$prefixGroupTitle, $groupTitle] = $this->resolveTokenGroups((string) $semanticToken);

                    $entry = LexiconCodex::where('semantic_token', $semanticToken)->first();

                    if ($entry) {
                        $currentPayloads = $entry->translation_payloads ?? [];
                        $currentPayloads[$langCode] = $incomingTranslation;
                        $entry->translation_payloads = $currentPayloads;
                        if ($langCode === 'gb' && $incomingTranslation !== '') {
                            $entry->default_lexicon_string = $incomingTranslation;
                        }
                        $entry->save();
                        $mergedCount++;
                    } else {
                        LexiconCodex::create([
                            'semantic_token' => $semanticToken,
                            'prefix_group_title' => $prefixGroupTitle,
                            'group_title' => $groupTitle,
                            'default_lexicon_string' => $incomingTranslation !== '' ? $incomingTranslation : $semanticToken,
                            'translation_payloads' => [$langCode => $incomingTranslation],
                        ]);
                        $createdCount++;
                    }
                }
            });

            if ($langCode !== 'gb') {
                Configuration::updateOrCreate(
                    ['configuration_token' => 'lexicon_label_' . $langCode],
                    ['configuration_payload' => $langName ?: strtoupper($langCode)]
                );
                $this->forgetCaches('global_settings');
            }

            $this->forgetCaches('lexicon_codex');

            $model = [
                'locale' => $langCode,
                'merged_count' => $mergedCount,
                'created_count' => $createdCount,
            ];
            $importMsg = "Successfully merged {$mergedCount} existing entries and added {$createdCount} new entries for language [{$langCode}].";

            return $this->jsonSuccess(
                lexicon('msg_Lexicon_ImportSuccess', $importMsg),
                $model
            );
        } catch (\Throwable $e) {
            $exceptionMsg = 'Import Exception: ' . $e->getMessage();

            return $this->jsonError(
                lexicon('msg_Lexicon_ImportException', $exceptionMsg),
                500
            );
        }
    }

    public function exportBlank(): StreamedResponse
    {
        $this->authoriseLexiconAccess();

        $entries = LexiconCodex::all()->mapWithKeys(function (LexiconCodex $entry): array {
            return [$entry->semantic_token => ''];
        })->toArray();

        $templateData = array_merge([
            '_lang' => 'new',
            '_lang_name' => 'New Language',
        ], $entries);

        $filename = 'lexicon_blank_template_' . now()->format('Y-m-d') . '.json';

        return response()->streamDownload(function () use ($templateData): void {
            echo json_encode($templateData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $filename, [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Derive default prefix_group_title and group_title from a semantic token name.
     *
     * @return array{0: string, 1: string}
     */
    private function resolveTokenGroups(string $semanticToken): array
    {
        if (str_starts_with($semanticToken, 'public_label_')) {
            $remainder = substr($semanticToken, 13);
            $parts = $remainder !== '' ? explode('_', $remainder) : [];

            return ['public_label', ! empty($parts[0]) ? $parts[0] : 'NotDefinedRight'];
        }

        if (str_starts_with($semanticToken, 'admin_label_')) {
            $remainder = substr($semanticToken, 12);
            $parts = $remainder !== '' ? explode('_', $remainder) : [];

            return ['admin_label', ! empty($parts[0]) ? $parts[0] : 'NotDefinedRight'];
        }

        $parts = explode('_', $semanticToken);
        if (count($parts) >= 3 && ! empty($parts[0]) && ! empty($parts[1])) {
            return [$parts[0], $parts[1]];
        }

        return [! empty($parts[0]) ? $parts[0] : 'NotDefinedRight', 'NotDefinedRight'];
    }
}