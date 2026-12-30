<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InstalledPack;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Full Blank Core Feature Pack lifecycle orchestrator:
 * - Ed25519-verified ZIP install & atomic in-place upgrade via PackagePipelineService
 * - Symlink-free asset publishing to public/packs/{slug}/
 * - Automatic Spatie permission seeding on install (preserved on uninstall, removed on Purge Data)
 * - Reverse `pack.json` `requires` dependency checking before toggle-off or uninstall
 * - Non-destructive uninstall vs. separate destructive Purge Data confirmation flow
 */
class FeaturePackLoaderService
{
    /**
     * Core tables that Purge Data is unconditionally forbidden from dropping.
     *
     * @var list<string>
     */
    private const PROTECTED_CORE_TABLES = [
        'users', 'user_attributes', 'roles', 'permissions', 'model_has_roles',
        'model_has_permissions', 'role_has_permissions', 'books', 'book_attributes',
        'grids', 'grid_modules', 'modules', 'module_attributes', 'book_modules',
        'book_module_attributes', 'table_of_contents', 'table_of_content_parameters',
        'thematic_bindings', 'configurations', 'lexicon_codex', 'audit_logs',
        'content_reports', 'content_tiers', 'media_credit', 'route_aliases',
        'installed_packs', 'migrations', 'sessions', 'cache', 'cache_locks',
        'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',
    ];

    public function __construct(
        protected PackagePipelineService $pipeline,
        protected PackBridgeService $packBridge,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Install or upgrade an Ed25519-verified Feature Pack ZIP archive.
     *
     * @return array{
     *     pack: InstalledPack,
     *     upgraded: bool,
     *     signed: bool,
     *     seeded_permissions: list<string>
     * }
     */
    public function installFromZip(string $zipPath, ?User $actor = null, bool $toggleMaintenance = true): array
    {
        if (filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('Feature Pack installation is disabled in Demo Mode.');
        }

        $staged = $this->pipeline->stageAndValidate($zipPath);
        $manifest = $staged['manifest'];

        $slug = strtolower(trim((string) ($manifest['slug'] ?? $manifest['pack_slug'] ?? '')));
        if ($slug === '' || preg_match('/^[a-z0-9_]+$/', $slug) !== 1) {
            $this->pipeline->cleanupStaging($staged['staging_path']);
            throw new RuntimeException('Package manifest must declare a valid lowercase snake_case slug.');
        }

        $title = trim((string) ($manifest['title'] ?? $manifest['pack_title'] ?? $slug));
        $version = trim((string) ($manifest['version'] ?? '1.0.0'));
        $minCore = trim((string) ($manifest['min_core_version'] ?? '1.0.0'));
        $runningCore = (string) config('app.version', '1.0.0');

        if (version_compare($runningCore, $minCore, '<')) {
            $this->pipeline->cleanupStaging($staged['staging_path']);
            throw new RuntimeException("Pack '{$slug}' requires MOWS Core >= {$minCore} (running {$runningCore}).");
        }

        $existing = InstalledPack::where('pack_slug', $slug)->first();
        $isUpgrade = $existing !== null;

        if ($isUpgrade && version_compare($version, (string) $existing->version, '<')) {
            $this->pipeline->cleanupStaging($staged['staging_path']);
            throw new RuntimeException("Version downgrade rejected for '{$slug}': installed {$existing->version}, uploaded {$version}.");
        }

        $this->assertRequiredPacksInstalled($manifest, $staged['staging_path']);

        $lockDir = storage_path('app/private/pack_staging');
        File::ensureDirectoryExists($lockDir);
        $lockFile = $lockDir.DIRECTORY_SEPARATOR.'.lock';
        File::put($lockFile, $slug.':'.now()->toIso8601String());

        $targetDir = base_path('packs'.DIRECTORY_SEPARATOR.$slug);

        try {
            $swapResult = $this->pipeline->installStagedPackage(
                stagedResult: $staged,
                targetDirectory: $targetDir,
                actor: $actor,
                toggleMaintenance: $toggleMaintenance,
                runMigrations: false
            );

            $this->publishPublicAssets($targetDir, $slug, $manifest);
            $this->runPackMigrations($targetDir, $slug, $manifest);
            $seededPermissions = $this->seedPackPermissions($manifest);

            $psr4 = is_array($manifest['psr4'] ?? null) ? $manifest['psr4'] : [];
            $primaryNamespace = $psr4 !== [] ? (string) array_key_first($psr4) : null;
            $providerClass = isset($manifest['provider']) ? trim((string) $manifest['provider']) : null;

            $manifestEncoded = (string) json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $pack = InstalledPack::updateOrCreate(
                ['pack_slug' => $slug],
                [
                    'pack_title' => $title,
                    'version' => $version,
                    'is_enabled' => true,
                    'namespace' => $primaryNamespace,
                    'provider_class' => $providerClass !== '' ? $providerClass : null,
                    'manifest_hash' => hash('sha256', $manifestEncoded),
                    'manifest_json' => $manifestEncoded,
                    'boot_error' => null,
                    'installed_at' => $existing?->installed_at ?? now(),
                ]
            );

            Cache::forget(InstalledPack::CACHE_KEY);

            $this->auditLogService->record(
                $actor,
                $isUpgrade ? 'feature_pack.upgraded' : 'feature_pack.installed',
                $pack,
                ($isUpgrade ? 'Upgraded' : 'Installed')." Feature Pack '{$slug}' v{$version}."
            );

            return [
                'pack' => $pack,
                'upgraded' => $isUpgrade,
                'signed' => (bool) $swapResult['signed'],
                'seeded_permissions' => $seededPermissions,
            ];
        } finally {
            if (is_file($lockFile)) {
                File::delete($lockFile);
            }
        }
    }

    /**
     * Find all currently enabled packs that declare `$packSlug` in their `requires` manifest block.
     *
     * @return list<string>
     */
    public function findActiveDependents(string $packSlug): array
    {
        $target = strtolower(trim($packSlug));
        $dependents = [];

        foreach (InstalledPack::enabled()->get() as $pack) {
            if (strtolower($pack->pack_slug) === $target) {
                continue;
            }

            $manifest = $pack->decodedManifest();
            $requires = $manifest['requires'] ?? [];

            if (! is_array($requires)) {
                continue;
            }

            // Support both list ["ai_core"] and associative map {"ai_core": "^1.0"}
            foreach ($requires as $key => $val) {
                $reqSlug = is_int($key) ? strtolower(trim((string) $val)) : strtolower(trim((string) $key));
                if ($reqSlug === $target) {
                    $dependents[] = $pack->pack_slug;
                    break;
                }
            }
        }

        return array_values(array_unique($dependents));
    }

    /**
     * Enable or disable an installed Feature Pack with reverse dependency protection.
     *
     * @return array{pack: InstalledPack, cascaded: list<string>}
     */
    public function toggle(
        string $packSlug,
        bool $enable,
        bool $cascadeDependents = false,
        ?User $actor = null
    ): array {
        $pack = InstalledPack::where('pack_slug', strtolower(trim($packSlug)))->firstOrFail();
        $cascaded = [];

        if (! $enable) {
            $dependents = $this->findActiveDependents($pack->pack_slug);
            if ($dependents !== [] && ! $cascadeDependents) {
                throw new RuntimeException(
                    "Cannot disable '{$pack->pack_slug}' while dependent pack(s) remain active: ".implode(', ', $dependents).'.'
                );
            }

            if ($dependents !== []) {
                InstalledPack::whereIn('pack_slug', $dependents)->update(['is_enabled' => false]);
                $cascaded = $dependents;
            }
        } else {
            $this->assertRequiredPacksInstalled($pack->decodedManifest());
        }

        $pack->update(['is_enabled' => $enable]);
        Cache::forget(InstalledPack::CACHE_KEY);

        $this->auditLogService->record(
            $actor,
            $enable ? 'feature_pack.enabled' : 'feature_pack.disabled',
            $pack,
            ($enable ? 'Enabled' : 'Disabled')." Feature Pack '{$pack->pack_slug}'."
        );

        return [
            'pack' => $pack->fresh(),
            'cascaded' => $cascaded,
        ];
    }

    /**
     * Non-destructive uninstall: removes packs/{slug}/ and public/packs/{slug}/
     * whilst preserving database tables and seeded Spatie permissions for safe reinstall.
     *
     * @return array{pack_slug: string, cascaded: list<string>}
     */
    public function uninstall(string $packSlug, bool $cascadeDependents = false, ?User $actor = null): array
    {
        if (filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('Feature Pack uninstallation is disabled in Demo Mode.');
        }

        $slug = strtolower(trim($packSlug));
        $pack = InstalledPack::where('pack_slug', $slug)->firstOrFail();

        $dependents = $this->findActiveDependents($slug);
        if ($dependents !== [] && ! $cascadeDependents) {
            throw new RuntimeException(
                "Cannot uninstall '{$slug}' while dependent pack(s) remain active: ".implode(', ', $dependents).'.'
            );
        }

        $cascaded = [];
        if ($dependents !== []) {
            InstalledPack::whereIn('pack_slug', $dependents)->update(['is_enabled' => false]);
            $cascaded = $dependents;
        }

        $packDir = base_path('packs'.DIRECTORY_SEPARATOR.$slug);
        if (is_dir($packDir)) {
            File::deleteDirectory($packDir);
        }

        $publicAssetsDir = public_path('packs'.DIRECTORY_SEPARATOR.$slug);
        if (is_dir($publicAssetsDir)) {
            File::deleteDirectory($publicAssetsDir);
        }

        $pack->update(['is_enabled' => false]);
        Cache::forget(InstalledPack::CACHE_KEY);

        $this->auditLogService->record(
            $actor,
            'feature_pack.uninstalled',
            $pack,
            "Non-destructively uninstalled Feature Pack '{$slug}' (database tables and permissions preserved)."
        );

        return [
            'pack_slug' => $slug,
            'cascaded' => $cascaded,
        ];
    }

    /**
     * Separate destructive Purge Data step: drops pack-declared purge_tables
     * (never Core tables), removes declared Spatie permissions, and deletes the registry row.
     *
     * @return array{pack_slug: string, dropped_tables: list<string>, removed_permissions: list<string>}
     */
    public function purgeData(string $packSlug, ?User $actor = null): array
    {
        if (filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('Feature Pack data purging is disabled in Demo Mode.');
        }

        $slug = strtolower(trim($packSlug));
        $pack = InstalledPack::where('pack_slug', $slug)->firstOrFail();

        if ($pack->is_enabled) {
            throw new RuntimeException("Disable or uninstall '{$slug}' before running Purge Data.");
        }

        $manifest = $pack->decodedManifest();
        $droppedTables = [];

        foreach ($manifest['purge_tables'] ?? [] as $tableName) {
            $clean = strtolower(trim((string) $tableName));
            if (
                $clean === ''
                || preg_match('/^[a-z0-9_]+$/', $clean) !== 1
                || in_array($clean, self::PROTECTED_CORE_TABLES, true)
            ) {
                continue;
            }

            if (Schema::hasTable($clean)) {
                Schema::drop($clean);
                $droppedTables[] = $clean;
            }
        }

        $removedPermissions = [];
        foreach ($manifest['permissions'] ?? [] as $permName) {
            $clean = strtolower(trim((string) $permName));
            if ($clean === '') {
                continue;
            }

            $deleted = Permission::where('name', $clean)->where('guard_name', 'web')->delete();
            if ($deleted > 0) {
                $removedPermissions[] = $clean;
            }
        }

        if ($removedPermissions !== []) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        $pack->delete();
        Cache::forget(InstalledPack::CACHE_KEY);

        $this->auditLogService->record(
            $actor,
            'feature_pack.purged',
            null,
            "Purged data for Feature Pack '{$slug}' (dropped ".count($droppedTables).' table(s), removed '.count($removedPermissions).' permission(s)).'
        );

        return [
            'pack_slug' => $slug,
            'dropped_tables' => $droppedTables,
            'removed_permissions' => $removedPermissions,
        ];
    }

    /**
     * Verify that all packs declared in `requires` are installed and enabled.
     *
     * @param  array<string, mixed>  $manifest
     */
    protected function assertRequiredPacksInstalled(array $manifest, ?string $stagingToClean = null): void
    {
        $requires = $manifest['requires'] ?? [];
        if (! is_array($requires) || $requires === []) {
            return;
        }

        $missing = [];
        foreach ($requires as $key => $val) {
            $reqSlug = is_int($key) ? strtolower(trim((string) $val)) : strtolower(trim((string) $key));
            if ($reqSlug !== '' && ! $this->packBridge->isFeatureEnabled($reqSlug)) {
                $missing[] = $reqSlug;
            }
        }

        if ($missing !== []) {
            if ($stagingToClean !== null) {
                $this->pipeline->cleanupStaging($stagingToClean);
            }

            throw new RuntimeException('Missing required active Feature Pack(s): '.implode(', ', $missing).'.');
        }
    }

    /**
     * Copy pre-compiled pack assets symlink-free into public/packs/{slug}/.
     *
     * @param  array<string, mixed>  $manifest
     */
    protected function publishPublicAssets(string $packDir, string $slug, array $manifest): void
    {
        $assetsRel = trim((string) ($manifest['assets'] ?? 'public'), '/\\ ');
        $sourceDir = $packDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $assetsRel);

        if (! is_dir($sourceDir)) {
            return;
        }

        $destDir = public_path('packs'.DIRECTORY_SEPARATOR.$slug);
        if (is_dir($destDir)) {
            File::deleteDirectory($destDir);
        }

        File::ensureDirectoryExists($destDir);
        File::copyDirectory($sourceDir, $destDir);
    }

    /**
     * Execute additive Laravel migrations bundled inside packs/{slug}/database/migrations.
     *
     * @param  array<string, mixed>  $manifest
     */
    protected function runPackMigrations(string $packDir, string $slug, array $manifest): void
    {
        $migrationsRel = trim((string) ($manifest['migrations'] ?? 'database/migrations'), '/\\ ');
        $fullPath = $packDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $migrationsRel);

        if (! is_dir($fullPath)) {
            return;
        }

        Artisan::call('migrate', [
            '--path' => "packs/{$slug}/{$migrationsRel}",
            '--force' => true,
        ]);
    }

    /**
     * Seed declared Spatie permissions on install and grant them to the webmaster role.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    protected function seedPackPermissions(array $manifest): array
    {
        $declared = $manifest['permissions'] ?? [];
        if (! is_array($declared) || $declared === []) {
            return [];
        }

        $seeded = [];
        $webmaster = Role::where('name', 'webmaster')->where('guard_name', 'web')->first();

        foreach ($declared as $permName) {
            $clean = strtolower(trim((string) $permName));
            if ($clean === '' || preg_match('/^[a-z0-9_]+$/', $clean) !== 1) {
                continue;
            }

            $permission = Permission::firstOrCreate([
                'name' => $clean,
                'guard_name' => 'web',
            ]);

            if ($webmaster !== null) {
                $webmaster->givePermissionTo($permission);
            }

            $seeded[] = $clean;
        }

        if ($seeded !== []) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $seeded;
    }
}
