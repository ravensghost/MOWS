<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DestroyAssetRequest;
use App\Http\Requests\Admin\StoreAssetRequest;
use App\Services\MediaStorageService;
use App\Services\SvgSanitisationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Manages listing, MIME-validated uploading, SVG sanitisation, and deletion
 * of general site image assets in /public/images/general/.
 */
class AssetController extends Controller
{
    /**
     * Render the Assets management hub for browser visits, or return the
     * JSON asset list for AJAX / Fetch requests.
     */
    public function index(Request $request): View|JsonResponse
    {
        $this->authoriseAccess(
            ['manage_assets', 'manage_thematic_bindings', 'manage_books', 'manage_themes', 'manage_pages', 'access_admin', 'access-admin'],
            'msg_GeneralImage_Unauthorised',
            'Unauthorised access to Asset Management.'
        );

        if (! $request->wantsJson() && ! $request->ajax()) {
            $systemBook = $this->loadSystemBook('/admin/assets');

            return view('admin.assets', compact('systemBook'));
        }

        $path = public_path('images/general');
        if (! File::exists($path)) {
            File::makeDirectory($path, 0755, true);
        }

        $files = File::files($path);
        $images = [];

        foreach ($files as $file) {
            $images[] = [
                'filename' => $file->getFilename(),
                'url' => asset('images/general/'.$file->getFilename()),
                'size' => round($file->getSize() / 1024, 1).' KB',
            ];
        }

        return $this->jsonSuccess(
            lexicon('msg_GeneralImage_Loaded', 'Assets loaded successfully.'),
            $images
        );
    }

    /**
     * Upload a new general site asset into /public/images/general/.
     */
    public function store(StoreAssetRequest $request, SvgSanitisationService $svgSanitiser): JsonResponse
    {
        $destinationPath = public_path('images/general');
        if (! File::exists($destinationPath)) {
            File::makeDirectory($destinationPath, 0755, true);
        }

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension() ?: 'webp');
        $filename = 'gen_'.time().'_'.Str::lower(Str::random(5)).'.'.$extension;

        if ($svgSanitiser->isSvg($file)) {
            $cleanSvg = $svgSanitiser->sanitiseUploadedFile($file, 'file');
            File::put($destinationPath.DIRECTORY_SEPARATOR.$filename, $cleanSvg);
        } else {
            $file->move($destinationPath, $filename);
        }

        $model = [
            'filename' => $filename,
            'url' => asset('images/general/'.$filename),
        ];

        return $this->jsonSuccess(
            lexicon('msg_GeneralImage_UploadSuccess', 'General site asset uploaded successfully.'),
            $model
        );
    }

    /**
     * Delete a general site asset from /public/images/general/.
     */
    public function destroy(DestroyAssetRequest $request): JsonResponse
    {
        $filename = basename((string) $request->validated('filename'));
        $filePath = public_path('images/general/'.$filename);

        if (File::exists($filePath)) {
            File::delete($filePath);

            return $this->jsonSuccess(
                lexicon('msg_GeneralImage_Deleted', 'Asset removed successfully.'),
                ['filename' => $filename]
            );
        }

        return $this->jsonError(
            lexicon('msg_GeneralImage_NotFound', 'Asset file not found.'),
            404
        );
    }

    /**
     * Scan for orphaned local media files (respecting the mandatory 24-hour grace window).
     */
    public function scanOrphans(MediaStorageService $mediaStorage): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_assets', 'manage_configurations', 'access_admin', 'access-admin'],
            'msg_GeneralImage_Unauthorised',
            'Unauthorised access to Asset Management.'
        );

        return $this->jsonSuccess(
            lexicon('msg_Assets_OrphanScanComplete', 'Orphaned media scan completed.'),
            $mediaStorage->scanOrphanedMedia()
        );
    }

    /**
     * Prune orphaned local media files outside the 24-hour grace window.
     */
    public function pruneOrphans(Request $request, MediaStorageService $mediaStorage): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_assets', 'manage_configurations', 'access_admin', 'access-admin'],
            'msg_GeneralImage_Unauthorised',
            'Unauthorised access to Asset Management.'
        );

        try {
            $result = $mediaStorage->pruneOrphanedMedia($request->user());

            return $this->jsonSuccess(
                lexicon('msg_Assets_OrphansPruned', 'Orphaned media pruning completed.'),
                $result
            );
        } catch (Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    /**
     * Dry-run scan for legacy raster images eligible for paced WebP conversion.
     */
    public function scanLegacyWebp(MediaStorageService $mediaStorage): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_assets', 'manage_configurations', 'access_admin', 'access-admin'],
            'msg_GeneralImage_Unauthorised',
            'Unauthorised access to Asset Management.'
        );

        return $this->jsonSuccess(
            lexicon('msg_Assets_WebpScanComplete', 'Legacy raster image scan completed.'),
            $mediaStorage->scanLegacyRasterImages()
        );
    }

    /**
     * Execute one paced AJAX batch of legacy raster-to-WebP conversions.
     */
    public function convertLegacyWebpBatch(Request $request, MediaStorageService $mediaStorage): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_assets', 'manage_configurations', 'access_admin', 'access-admin'],
            'msg_GeneralImage_Unauthorised',
            'Unauthorised access to Asset Management.'
        );

        $batchSize = max(1, min(20, (int) $request->input('batch_size', 5)));
        $keepOriginals = $request->boolean('keep_originals', true);

        try {
            $result = $mediaStorage->convertLegacyImagesBatch($batchSize, $keepOriginals, $request->user());

            return $this->jsonSuccess(
                lexicon('msg_Assets_WebpBatchComplete', 'Legacy WebP conversion batch completed.'),
                $result
            );
        } catch (Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }
}
