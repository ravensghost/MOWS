<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ThematicBinding;
use App\Services\SvgSanitisationService;
use App\Services\ThematicBindingCssParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Manages Thematic Bindings (Skins), CSS token compilation, and skin ZIP
 * import/export with optimistic concurrency protection.
 *
 * [FUTURE: Track 1 | Service Extraction] Delegate CSS token compilation and skin folder operations to ThematicBindingService.
 */
class ThematicBindingController extends Controller
{
    public function __construct(
        private readonly ThematicBindingCssParser $cssParser
    ) {}

    /**
     * Display the Thematic Bindings & Skin Engine manager.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_themes'],
            'msg_ThematicBindings_Unauthorised',
            'Unauthorised access to the Theme & Skin Engine.'
        );

        $systemBook = $this->loadSystemBook('/admin/thematic-bindings');
        $skins = ThematicBinding::orderBy('binding_title')->get();

        // Reuse the exact same cache key as AppServiceProvider
        $activeSkinArray = Cache::rememberForever('active_skin_default_array', function (): ?array {
            $skin = ThematicBinding::where('is_global_default', 1)->first();

            return $skin ? $skin->toArray() : null;
        });
        $defaultSkin = $activeSkinArray ? (object) $activeSkinArray : null;

        // 1. Scan resources/css/ for all active --theme-* variables, their usage, and their default fallbacks
        [$themeUsage, $discoveredDefaults] = $this->cssParser->scanThemeVariableUsage();

        // 2. Read saved custom values from theme.css (if it exists)
        $savedVariables = $defaultSkin
            ? $this->cssParser->parseSavedVariables(public_path('skins/' . $defaultSkin->directory_name . '/css/theme.css'))
            : [];

        // 3. Merge active variables with saved values or CSS fallbacks
        $themeVariables = [];
        foreach ($discoveredDefaults as $varName => $defaultFallback) {
            $themeVariables[$varName] = $savedVariables[$varName] ?? $defaultFallback;
        }

        $structuralOptions = $this->cssParser->getStructuralOptions();
        $groupedVars = $this->cssParser->buildGroupedVariables($themeVariables, $themeUsage);

        return view('admin.thematic_bindings', compact(
            'skins',
            'defaultSkin',
            'themeVariables',
            'themeUsage',
            'groupedVars',
            'structuralOptions',
            'systemBook'
        ));
    }

    /**
     * Compile and save active skin CSS variables and custom head injection
     * with optimistic concurrency protection.
     */
    public function updateCss(Request $request): JsonResponse|RedirectResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_themes'],
            'msg_ThematicBindings_Unauthorised',
            'Unauthorised access to the Theme & Skin Engine.'
        );

        $request->validate([
            'theme_vars'            => 'nullable|array',
            'custom_head_injection' => 'nullable|string',
        ]);

        $defaultSkin = ThematicBinding::where('is_global_default', 1)->first();

        if (! $defaultSkin) {
            return $this->jsonError(
                lexicon('msg_ThematicBindings_NoDefaultSkin', 'No active global default skin found.'),
                422
            );
        }

        if ($conflict = $this->checkOptimisticConcurrency($request, $defaultSkin)) {
            return $conflict;
        }

        $defaultSkin->update([
            'custom_head_injection' => $request->input('custom_head_injection'),
        ]);

        $cssPath = public_path('skins/' . $defaultSkin->directory_name . '/css/theme.css');
        $dir = dirname($cssPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        [$usageMap] = $this->cssParser->scanThemeVariableUsage();
        $cssContent = $this->cssParser->compileRootCss((array) $request->input('theme_vars', []), $usageMap);

        file_put_contents($cssPath, $cssContent);

        // Always advance updated_at so concurrent theme.css edits are detected even when custom_head_injection is unchanged.
        $defaultSkin->touch();

        $this->forgetCaches(['active_skin_default_array', 'widget_active_skin_folder']);

        $message = lexicon('msg_ThematicBindings_CssUpdated', 'Visual theme settings updated successfully.');

        if ($request->ajax() || $request->wantsJson()) {
            return $this->jsonSuccess($message, $defaultSkin->fresh());
        }

        return redirect('/admin/thematic-bindings')->with('status', $message);
    }

    /**
     * Upload, sanitise, and register a Skin ZIP package.
     */
    public function upload(Request $request, SvgSanitisationService $svgSanitiser): JsonResponse|RedirectResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_themes'],
            'msg_ThematicBindings_Unauthorised',
            'Unauthorised access to the Theme & Skin Engine.'
        );

        $request->validate([
            'skin_package' => 'required|file|mimes:zip|max:10240',
        ]);

        $zip = new ZipArchive();
        $file = $request->file('skin_package');

        if ($zip->open((string) $file->getRealPath()) === true) {
            $directoryName = 'skin_' . time();
            $extractPath = public_path('skins/' . $directoryName);

            $zip->extractTo($extractPath);
            $zip->close();

            try {
                $svgSanitiser->sanitiseDirectory($extractPath, 'skin_package');
            } catch (ValidationException $e) {
                File::deleteDirectory($extractPath);

                $errorMessage = $e->validator->errors()->first()
                    ?: lexicon('msg_Security_InvalidSvg', 'The uploaded skin package contains a malformed or unsafe SVG file and was rejected.');

                if ($request->ajax() || $request->wantsJson()) {
                    return $this->jsonError($errorMessage, 422);
                }

                return back()->with('error', $errorMessage);
            }

            $this->forgetCaches('mows_fonts_manifest');

            $model = ThematicBinding::create([
                'binding_title'     => 'Imported Skin (' . date('M d, Y') . ')',
                'directory_name'    => $directoryName,
                'package_version'   => '1.0',
                'is_active'         => 1,
                'is_global_default' => 0,
            ]);

            $message = lexicon('msg_ThematicBindings_SkinUploaded', 'Skin package uploaded and installed successfully.');

            if ($request->ajax() || $request->wantsJson()) {
                return $this->jsonSuccess($message, $model);
            }

            return redirect('/admin/thematic-bindings')->with('status', $message);
        }

        $errorMessage = lexicon('msg_ThematicBindings_ZipExtractError', 'Failed to extract the zip archive.');

        if ($request->ajax() || $request->wantsJson()) {
            return $this->jsonError($errorMessage, 422);
        }

        return back()->with('error', $errorMessage);
    }

    /**
     * Set the selected skin as the site-wide global default.
     */
    public function activate(Request $request, ThematicBinding $thematicBinding): JsonResponse|RedirectResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_themes'],
            'msg_ThematicBindings_Unauthorised',
            'Unauthorised access to the Theme & Skin Engine.'
        );

        ThematicBinding::query()->update(['is_global_default' => 0]);
        $thematicBinding->update(['is_global_default' => 1]);

        $this->forgetCaches(['active_skin_default_array', 'widget_active_skin_folder']);

        $message = lexicon('msg_ThematicBindings_SkinActivated', 'Skin is now the global default.') . " ({$thematicBinding->binding_title})";

        if ($request->ajax() || $request->wantsJson()) {
            return $this->jsonSuccess($message, $thematicBinding);
        }

        return redirect('/admin/thematic-bindings')->with('status', $message);
    }

    /**
     * Export a skin directory as a downloadable ZIP archive.
     */
    public function export(ThematicBinding $thematicBinding): BinaryFileResponse|RedirectResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_themes'],
            'msg_ThematicBindings_Unauthorised',
            'Unauthorised access to the Theme & Skin Engine.'
        );

        $folderPath = public_path('skins/' . $thematicBinding->directory_name);

        if (! is_dir($folderPath)) {
            return back()->with('error', lexicon('msg_ThematicBindings_DirNotFound', 'Skin directory not found on the server.'));
        }

        $zipFileName = $thematicBinding->directory_name . '_export.zip';
        $zipFilePath = storage_path('app/public/' . $zipFileName);

        $zip = new ZipArchive();
        if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($folderPath),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $file) {
                if (! $file->isDir()) {
                    $filePath = $file->getRealPath();
                    $relativePath = substr((string) $filePath, strlen($folderPath) + 1);
                    $zip->addFile((string) $filePath, $relativePath);
                }
            }
            $zip->close();
        }

        return response()->download($zipFilePath)->deleteFileAfterSend(true);
    }
}