<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Configuration;
use App\Models\LexiconCodex;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Manages the database-driven Lexicon Codex, supporting bulk multi-locale
 * updates, single-term creation/editing, and prefix/subgroup cleanup.
 */
class LexiconCodexController extends Controller
{
    /**
     * Display the Lexicon Codex Manager hub.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_lexicon_codex', 'manage_lexicon', 'access_admin', 'access-admin'],
            'msg_Lexicon_Unauthorised',
            'Unauthorised access to Lexicon Codex Manager.'
        );

        $systemBook = $this->loadSystemBook('/admin/lexicon-codex');

        $locales = [];
        $codexEntries = LexiconCodex::orderBy('prefix_group_title')
            ->orderBy('group_title')
            ->orderBy('semantic_token')
            ->get();

        $activeSkin = Configuration::where('configuration_token', 'active_skin')->value('configuration_payload') ?? 'default';
        $customLabels = Configuration::where('configuration_token', 'like', 'lexicon_label_%')
            ->pluck('configuration_payload', 'configuration_token')
            ->toArray();

        foreach ($codexEntries as $entry) {
            if (is_array($entry->translation_payloads)) {
                foreach (array_keys($entry->translation_payloads) as $langCode) {
                    if ($langCode === 'gb') {
                        $locales[$langCode] = 'English';
                    } else {
                        $settingKey = 'lexicon_label_'.$langCode;
                        $locales[$langCode] = $customLabels[$settingKey] ?? strtoupper((string) $langCode);
                    }
                }
            }
        }

        if (! isset($locales['gb'])) {
            $locales['gb'] = 'English';
        }

        $groupedTerms = $codexEntries->groupBy('prefix_group_title')->map(static function ($groupEntries) {
            return $groupEntries->groupBy('group_title');
        });

        return view('admin.lexicon_codex', compact('groupedTerms', 'locales', 'activeSkin', 'systemBook'));
    }

    /**
     * Perform a bulk table update or single-term create/update on the Lexicon Codex.
     */
    public function update(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_lexicon_codex', 'manage_lexicon', 'access_admin', 'access-admin'],
            'msg_Lexicon_Unauthorised',
            'Unauthorised access to Lexicon Codex Manager.'
        );

        $data = $request->input('lexicon_entries');
        $model = null;

        // 1. Bulk Table Update
        if (is_array($data)) {
            $updatedModels = [];

            DB::transaction(static function () use ($data, &$updatedModels): void {
                foreach ($data as $id => $localeData) {
                    $entry = LexiconCodex::find($id);

                    if ($entry && is_array($localeData)) {
                        $payloads = $entry->translation_payloads ?? [];
                        foreach ($localeData as $locale => $value) {
                            $payloads[strtolower((string) $locale)] = $value;
                        }
                        $entry->translation_payloads = $payloads;
                        if (isset($payloads['gb']) && $payloads['gb'] !== '') {
                            $entry->default_lexicon_string = $payloads['gb'];
                        }
                        $entry->save();
                        $updatedModels[] = $entry;
                    }
                }
            });

            $model = $updatedModels;
            $this->forgetCaches('lexicon_codex');
        }
        // 2. Single Entry Create / Edit Modal Support
        elseif ($request->filled('semantic_token')) {
            $semanticToken = trim((string) $request->input('semantic_token'));
            $incomingPayloads = $request->input('translation_payloads', []);
            [$defaultPrefixGroup, $defaultGroup] = $this->resolveTokenGroups($semanticToken);

            $entry = $request->filled('id')
                ? LexiconCodex::find($request->input('id'))
                : LexiconCodex::where('semantic_token', $semanticToken)->first();

            $payloads = $entry ? ($entry->translation_payloads ?? []) : [];
            if (is_array($incomingPayloads)) {
                foreach ($incomingPayloads as $locale => $val) {
                    $payloads[strtolower((string) $locale)] = $val ?? '';
                }
            }

            $defaultLexiconString = (! empty($payloads['gb']))
                ? $payloads['gb']
                : ($entry->default_lexicon_string ?? $semanticToken);

            $attributes = [
                'semantic_token' => $semanticToken,
                'prefix_group_title' => $request->input('prefix_group_title') ?: $defaultPrefixGroup,
                'group_title' => $request->input('group_title') ?: $defaultGroup,
                'default_lexicon_string' => $defaultLexiconString,
                'translation_payloads' => $payloads,
            ];

            if ($entry) {
                $entry->update($attributes);
            } else {
                $entry = LexiconCodex::create($attributes);
            }

            $model = $entry;
            $this->forgetCaches('lexicon_codex');
        }

        return $this->jsonSuccess(
            lexicon('msg_Lexicon_TermUpdated', 'Lexicon term updated successfully.'),
            $model
        );
    }

    /**
     * Delete a single lexicon term by ID.
     */
    public function destroyTerm(int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_lexicon_codex', 'manage_lexicon', 'access_admin', 'access-admin'],
            'msg_Lexicon_Unauthorised',
            'Unauthorised access to Lexicon Codex Manager.'
        );

        $model = LexiconCodex::findOrFail($id);
        $model->delete();
        $this->forgetCaches('lexicon_codex');

        return $this->jsonSuccess(
            lexicon('msg_Lexicon_TermDeleted', 'Lexicon term deleted successfully.'),
            $model
        );
    }

    /**
     * Delete all lexicon terms belonging to a prefix group.
     */
    public function destroyGroup(string $groupName): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_lexicon_codex', 'manage_lexicon', 'access_admin', 'access-admin'],
            'msg_Lexicon_Unauthorised',
            'Unauthorised access to Lexicon Codex Manager.'
        );

        $deletedCount = LexiconCodex::where('prefix_group_title', $groupName)->delete();
        $this->forgetCaches('lexicon_codex');

        return $this->jsonSuccess(
            lexicon('msg_Lexicon_GroupDeleted', 'Lexicon prefix group deleted successfully.'),
            [
                'prefix_group_title' => $groupName,
                'deleted_count' => $deletedCount,
            ]
        );
    }

    /**
     * Delete all lexicon terms belonging to a specific prefix group and subgroup.
     */
    public function destroySubgroup(string $prefixGroupTitle, string $groupTitle): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_lexicon_codex', 'manage_lexicon', 'access_admin', 'access-admin'],
            'msg_Lexicon_Unauthorised',
            'Unauthorised access to Lexicon Codex Manager.'
        );

        $deletedCount = LexiconCodex::where('prefix_group_title', $prefixGroupTitle)
            ->where('group_title', $groupTitle)
            ->delete();
        $this->forgetCaches('lexicon_codex');

        return $this->jsonSuccess(
            lexicon('msg_Lexicon_SubgroupDeleted', 'Lexicon subgroup deleted successfully.'),
            [
                'prefix_group_title' => $prefixGroupTitle,
                'group_title' => $groupTitle,
                'deleted_count' => $deletedCount,
            ]
        );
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
