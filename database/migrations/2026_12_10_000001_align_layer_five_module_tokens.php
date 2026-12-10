<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Align Layer 5 module tokens, merge character_career_record into
     * persona_chronological_register, and normalise insignia_badge JSON keys.
     */
    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $now = now();

        DB::transaction(function () use ($now): void {
            // 1. Merge character_career_record into persona_chronological_register
            $legacyCareer = DB::table('modules')
                ->where('module_token', 'character_career_record')
                ->first();

            $canonicalRegister = DB::table('modules')
                ->where('module_token', 'persona_chronological_register')
                ->first();

            $registerDefaults = json_encode([
                'title' => 'Chronological Register',
                'scope_target' => '',
                'event_types' => '',
                'limit' => '15',
            ]);

            if ($legacyCareer) {
                if ($canonicalRegister) {
                    if (Schema::hasTable('book_modules')) {
                        DB::table('book_modules')
                            ->where('module_id', $legacyCareer->id)
                            ->update([
                                'module_id' => $canonicalRegister->id,
                                'updated_at' => $now,
                            ]);
                    }

                    DB::table('modules')
                        ->where('id', $canonicalRegister->id)
                        ->update([
                            'module_title' => 'Persona Chronological Register',
                            'module_default_settings' => $registerDefaults,
                            'updated_at' => $now,
                        ]);

                    DB::table('modules')
                        ->where('id', $legacyCareer->id)
                        ->delete();
                } else {
                    DB::table('modules')
                        ->where('id', $legacyCareer->id)
                        ->update([
                            'module_token' => 'persona_chronological_register',
                            'module_title' => 'Persona Chronological Register',
                            'module_default_settings' => $registerDefaults,
                            'updated_at' => $now,
                        ]);
                }
            } elseif ($canonicalRegister) {
                DB::table('modules')
                    ->where('id', $canonicalRegister->id)
                    ->update([
                        'module_default_settings' => $registerDefaults,
                        'updated_at' => $now,
                    ]);
            }

            // 2. Rename the 5 legacy module tokens safely (collision-aware)
            $renames = [
                'rank_badge' => [
                    'module_token' => 'insignia_badge',
                    'module_title' => 'Insignia Badge',
                    'module_default_settings' => json_encode([
                        'insignia_catalogue' => 'DefaultSet',
                        'base_colour' => '#1a1a1aFF',
                        'division_colour' => '#ffffffFF',
                        'mid_type' => 'css',
                        'mid_asset' => '',
                        'top_type' => 'image',
                        'top_asset' => 'default.png',
                    ]),
                ],
                'unread_messages' => [
                    'module_token' => 'unread_correspondence',
                    'module_title' => 'Unread Correspondence',
                    'module_default_settings' => json_encode([
                        'title' => 'Unread Correspondence',
                    ]),
                ],
                'fleet_directory' => [
                    'module_token' => 'satellite_directory',
                    'module_title' => 'Satellite Network Directory',
                    'module_default_settings' => json_encode([
                        'title' => 'Allied Satellite Directory',
                        'satellite_urls' => '',
                    ]),
                ],
                'manifest_descriptions' => [
                    'module_token' => 'division_synopses',
                    'module_title' => 'Division Synopses',
                    'module_default_settings' => json_encode([
                        'division_catalogue_id' => '',
                    ]),
                ],
                'message' => [
                    'module_token' => 'announcement_marquee',
                    'module_title' => 'Announcement Marquee',
                    'module_default_settings' => json_encode([
                        'heading_text' => 'ALERT',
                        'message_body' => 'Important announcement here.',
                    ]),
                ],
            ];

            foreach ($renames as $oldToken => $target) {
                $oldRow = DB::table('modules')
                    ->where('module_token', $oldToken)
                    ->first();

                if (! $oldRow) {
                    continue;
                }

                $existingTarget = DB::table('modules')
                    ->where('module_token', $target['module_token'])
                    ->first();

                if ($existingTarget) {
                    if (Schema::hasTable('book_modules')) {
                        DB::table('book_modules')
                            ->where('module_id', $oldRow->id)
                            ->update([
                                'module_id' => $existingTarget->id,
                                'updated_at' => $now,
                            ]);
                    }

                    DB::table('modules')
                        ->where('id', $existingTarget->id)
                        ->update([
                            'module_title' => $target['module_title'],
                            'module_default_settings' => $target['module_default_settings'],
                            'updated_at' => $now,
                        ]);

                    DB::table('modules')
                        ->where('id', $oldRow->id)
                        ->delete();
                } else {
                    DB::table('modules')
                        ->where('id', $oldRow->id)
                        ->update([
                            'module_token' => $target['module_token'],
                            'module_title' => $target['module_title'],
                            'module_default_settings' => $target['module_default_settings'],
                            'updated_at' => $now,
                        ]);
                }
            }

            // 3. Normalise JSON keys inside book_modules.book_config for insignia_badge instances
            if (Schema::hasTable('book_modules')) {
                $insigniaBadgeId = DB::table('modules')
                    ->where('module_token', 'insignia_badge')
                    ->value('id');

                if ($insigniaBadgeId) {
                    $instances = DB::table('book_modules')
                        ->where('module_id', $insigniaBadgeId)
                        ->whereNotNull('book_config')
                        ->get(['id', 'book_config']);

                    $keyMap = [
                        'rank_set' => 'insignia_catalogue',
                        'base_color' => 'base_colour',
                        'dept_color' => 'division_colour',
                    ];

                    foreach ($instances as $instance) {
                        $config = json_decode((string) $instance->book_config, true);

                        if (! is_array($config)) {
                            continue;
                        }

                        $changed = false;

                        foreach ($keyMap as $legacyKey => $canonicalKey) {
                            if (array_key_exists($legacyKey, $config)) {
                                if (! array_key_exists($canonicalKey, $config)) {
                                    $config[$canonicalKey] = $config[$legacyKey];
                                }
                                unset($config[$legacyKey]);
                                $changed = true;
                            }
                        }

                        if ($changed) {
                            DB::table('book_modules')
                                ->where('id', $instance->id)
                                ->update([
                                    'book_config' => json_encode($config),
                                    'updated_at' => $now,
                                ]);
                        }
                    }
                }
            }
        });

        Cache::forget('module_manifest');
        Cache::forget('mows_widget_manifest');
    }

    /**
     * Reverse the Layer 5 module token renames.
     */
    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $now = now();

        DB::transaction(function () use ($now): void {
            $reverts = [
                'insignia_badge' => [
                    'module_token' => 'rank_badge',
                    'module_title' => 'Rank Badge',
                ],
                'unread_correspondence' => [
                    'module_token' => 'unread_messages',
                    'module_title' => 'Unread Messages',
                ],
                'satellite_directory' => [
                    'module_token' => 'fleet_directory',
                    'module_title' => 'Allied Sim Docking Directory',
                ],
                'division_synopses' => [
                    'module_token' => 'manifest_descriptions',
                    'module_title' => 'Manifest Descriptions',
                ],
                'announcement_marquee' => [
                    'module_token' => 'message',
                    'module_title' => 'Scrolling Marquee',
                ],
            ];

            foreach ($reverts as $canonicalToken => $legacy) {
                $existsLegacy = DB::table('modules')
                    ->where('module_token', $legacy['module_token'])
                    ->exists();

                if (! $existsLegacy) {
                    DB::table('modules')
                        ->where('module_token', $canonicalToken)
                        ->update([
                            'module_token' => $legacy['module_token'],
                            'module_title' => $legacy['module_title'],
                            'updated_at' => $now,
                        ]);
                }
            }
        });

        Cache::forget('module_manifest');
        Cache::forget('mows_widget_manifest');
    }
};