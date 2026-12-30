<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBookRequest;
use App\Http\Requests\Admin\UpdateBookModuleConfigRequest;
use App\Http\Requests\Admin\UpdateBookRequest;
use App\Models\Book;
use App\Models\BookModule;
use App\Models\Grid;
use App\Models\Metadata;
use App\Models\Module;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;

/**
 * Manages database-driven Books (pages), their normalised per-page layout flags
 * and two-part access clearance, and attached Grid modules with codeless-first
 * guardrails, optimistic concurrency checks, and audit trail logging.
 */
class BookController extends Controller
{
    /**
     * Display a listing of books and grid configurations.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'access_admin'],
            'msg_Book_Unauthorised',
            'Unauthorised access to Book Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/books');

        $books = Book::with(['modules', 'grid', 'attributes'])->orderBy('book_title')->get();
        $grids = Grid::with('gridModules')->orderBy('grid_title')->get();
        $modules = Module::orderBy('module_title')->get();
        $availableModules = get_module_manifest();
        $forms = Metadata::where('meta_mode', 'form')->orderBy('metadata_title')->get();
        $permissions = Permission::orderBy('name')->get();

        return view('admin.books', compact(
            'systemBook',
            'books',
            'modules',
            'grids',
            'availableModules',
            'permissions',
            'forms'
        ));
    }

    /**
     * Display the visual Book & Grid Builder for creating a new Book.
     */
    public function create(): View
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'access_admin'],
            'msg_Book_Unauthorised',
            'Unauthorised access to Book Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/books-grid-builder');

        $grids = Grid::with('gridModules')->orderBy('grid_title')->get();
        $modules = Module::orderBy('module_title')->get();
        $availableModules = get_module_manifest();
        $permissions = Permission::orderBy('name')->get();
        $forms = Metadata::where('meta_mode', 'form')->orderBy('metadata_title')->get();
        $book = new Book;

        return view('admin.books_grid_builder', compact(
            'systemBook',
            'book',
            'grids',
            'modules',
            'availableModules',
            'permissions',
            'forms'
        ));
    }

    /**
     * Display the visual Book & Grid Builder for editing an existing Book.
     */
    public function edit(Book $book): View
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'access_admin'],
            'msg_Book_Unauthorised',
            'Unauthorised access to Book Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/books-grid-builder');

        $book->load(['modules', 'attributes']);
        $grids = Grid::with('gridModules')->orderBy('grid_title')->get();
        $modules = Module::orderBy('module_title')->get();
        $availableModules = get_module_manifest();
        $permissions = Permission::orderBy('name')->get();
        $forms = Metadata::where('meta_mode', 'form')->orderBy('metadata_title')->get();

        return view('admin.books_grid_builder', compact(
            'systemBook',
            'book',
            'grids',
            'modules',
            'availableModules',
            'permissions',
            'forms'
        ));
    }

    /**
     * Store a newly created book in storage.
     */
    public function store(StoreBookRequest $request, AuditLogService $auditLogService): JsonResponse
    {
        $validated = $request->validated();

        $bookUrl = $this->normaliseBookUrl($request->filled('book_url') ? (string) $validated['book_url'] : (string) $validated['book_title']
        );

        if ($this->isReservedBookUrl($bookUrl)) {
            return $this->jsonError(
                lexicon(
                    'msg_BookBuilder_ReservedUrl',
                    'That URL collides with a reserved system route prefix and cannot be used for a custom Book.'
                ),
                422
            );
        }

        if (Book::where('book_url', $bookUrl)->exists()) {
            return $this->jsonError(
                lexicon('msg_BookBuilder_UrlTaken', 'That URL is already taken.'),
                422
            );
        }

        $book = Book::create([
            'book_title' => $validated['book_title'],
            'book_url' => $bookUrl,
            'is_published' => $request->boolean('is_published', false),
            'grid_id' => $validated['grid_id'] ?? null,
        ]);

        $this->syncBookAttributes($book, $request, isCreate: true);
        $this->syncBookModules($book, $request);

        $auditLogService->record($request->user(),
            'book.created',
            $book,
            "Created book '{$book->book_title}' ({$book->book_url})."
        );

        return $this->jsonSuccess(
            lexicon('msg_Book_Created', 'Book created successfully.'),
            $book->fresh()->load(['modules', 'attributes'])
        );
    }

    /**
     * Update the specified book in storage.
     */
    public function update(UpdateBookRequest $request, Book $book, AuditLogService $auditLogService): JsonResponse
    {
        if ($conflict = $this->checkOptimisticConcurrency($request, $book)) {
            return $conflict;
        }

        $validated = $request->validated();

        $bookUrl = $this->normaliseBookUrl($request->filled('book_url') ? (string) $validated['book_url'] : (string) $validated['book_title']
        );

        $existingNormalised = strtolower(Book::normaliseUrl((string) $book->book_url));
        $incomingNormalised = strtolower(Book::normaliseUrl($bookUrl));
        $isPublished = $request->boolean('is_published', false);

        if ($this->isCoreRecoveryBookUrl((string) $book->book_url)) {
            if (! $isPublished) {
                return $this->jsonError(
                    lexicon(
                        'msg_BookBuilder_CoreBookLockedPublished',
                        'Core recovery Books cannot be unpublished.'
                    ),
                    422
                );
            }

            if ($existingNormalised !== $incomingNormalised) {
                return $this->jsonError(
                    lexicon(
                        'msg_BookBuilder_CoreBookLockedUrl',
                        'Core recovery Books cannot have their URL path changed.'
                    ),
                    422
                );
            }
        } elseif ($existingNormalised !== $incomingNormalised && $this->isReservedBookUrl($bookUrl)) {
            return $this->jsonError(
                lexicon(
                    'msg_BookBuilder_ReservedUrl',
                    'That URL collides with a reserved system route prefix and cannot be used for a custom Book.'
                ),
                422
            );
        }

        if (Book::where('book_url', $bookUrl)->where('id', '!=', $book->id)->exists()) {
            return $this->jsonError(
                lexicon('msg_BookBuilder_UrlTaken', 'That URL is already taken.'),
                422
            );
        }

        $book->update([
            'book_title' => $validated['book_title'],
            'book_url' => $bookUrl,
            'is_published' => $isPublished,
            'grid_id' => $validated['grid_id'] ?? null,
        ]);

        $this->syncBookAttributes($book, $request, isCreate: false);
        $this->syncBookModules($book, $request);
        $book->touch();

        $auditLogService->record($request->user(),
            'book.updated',
            $book,
            "Updated book '{$book->book_title}' ({$book->book_url})."
        );

        return $this->jsonSuccess(
            lexicon('msg_Book_Updated', 'Book updated successfully.'),
            $book->fresh()->load(['modules', 'attributes'])
        );
    }

    /**
     * Remove the specified book from storage.
     */
    public function destroy(Book $book, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'access_admin'],
            'msg_Book_Unauthorised',
            'Unauthorised access to Book Management.'
        );

        if ($this->isCoreRecoveryBookUrl((string) $book->book_url)) {
            return $this->jsonError(
                lexicon(
                    'msg_BookBuilder_CoreBookLockedDelete',
                    'Core recovery Books are protected and cannot be deleted.'
                ),
                422
            );
        }

        $model = $book;
        $title = $book->book_title;
        $url = $book->book_url;

        $book->delete();

        $auditLogService->record(
            auth()->user(),
            'book.deleted',
            $model,
            "Deleted book '{$title}' ({$url})."
        );

        return $this->jsonSuccess(
            lexicon('msg_Book_Deleted', 'Book deleted successfully.'),
            $model
        );
    }

    /**
     * Directly update an attached module's normalised `book_module_attributes` payload for a Book.
     */
    public function updateModuleConfig(
        UpdateBookModuleConfigRequest $request,
        Book $book,
        Module $module,
        AuditLogService $auditLogService
    ): JsonResponse {
        if ($conflict = $this->checkOptimisticConcurrency($request, $book)) {
            return $conflict;
        }

        $rawConfig = $request->input('book_config', []);
        $payloads = [];

        if (is_array($rawConfig)) {
            foreach ($rawConfig as $key => $value) {
                $keyName = (string) $key;
                if (in_array($keyName, BookModule::CLEARANCE_ATTRIBUTE_KEYS, true)) {
                    continue;
                }

                if (is_scalar($value) || $value === null) {
                    $stringVal = (string) ($value ?? '');
                    if ($keyName === 'content') {
                        $stringVal = purify_html($stringVal);
                    }
                    $payloads[$keyName] = $stringVal;
                }
            }
        }

        DB::transaction(function () use ($book, $module, $payloads): void {
            $bookModule = BookModule::where('book_id', $book->id)
                ->where('module_id', $module->id)
                ->first();

            if (! $bookModule) {
                $defaultCellId = $book->grid?->gridModules()->orderBy('id')->value('id');
                $bookModule = BookModule::create([
                    'book_id' => $book->id,
                    'module_id' => $module->id,
                    'grid_module_id' => $defaultCellId,
                    'module_sort_order' => 0,
                    'is_visible' => true,
                ]);
            }

            $bookModule->syncAttrs($payloads, preserveKeys: BookModule::CLEARANCE_ATTRIBUTE_KEYS);
        });

        $book->touch();

        $auditLogService->record($request->user(),
            'book.module_config_updated',
            $book,
            "Updated module '{$module->module_title}' content on book '{$book->book_title}' ({$book->book_url})."
        );

        return $this->jsonSuccess(
            lexicon('msg_Book_ModuleConfigUpdated', 'Module content saved successfully.'),
            [
                'module_id' => $module->id,
                'book_config' => $payloads,
                'updated_at' => $book->fresh()?->updated_at?->toIso8601String(),
            ]
        );
    }

    /**
     * Transactionally clone a Book (deep-copying book_attributes, book_modules,
     * and book_module_attributes) onto a unique normalised URL while stripping
     * locked Core system-book flags and pack_slug ownership.
     */
    public function cloneBook(Request $request, Book $book, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'access_admin'],
            'msg_Book_Unauthorised',
            'Unauthorised access to Book Management.'
        );

        $book->load(['attributes', 'bookModules.attributes']);

        $cloned = DB::transaction(function () use ($book): Book {
            $baseSlug = trim((string) preg_replace('#^/+#', '', (string) $book->book_url));
            $baseSlug = Str::slug(str_replace('/', '-', $baseSlug !== '' ? $baseSlug : $book->book_title));
            if ($baseSlug === '') {
                $baseSlug = 'book';
            }

            $candidateUrl = '/'.$baseSlug.'-copy';
            $suffix = 2;
            while (
                Book::where('book_url', $candidateUrl)->exists()
                || $this->isReservedBookUrl($candidateUrl)
            ) {
                $candidateUrl = '/'.$baseSlug.'-copy-'.$suffix;
                $suffix++;
            }

            $newBook = Book::create([
                'book_title' => $book->book_title.' (Copy)',
                'book_url' => $candidateUrl,
                'is_published' => false,
                'grid_id' => $book->grid_id,
                'pack_slug' => null,
            ]);

            $attrs = $book->getAttrsArray();
            if ($attrs !== []) {
                $newBook->setAttrs($attrs);
            }

            foreach ($book->bookModules as $sourcePivot) {
                $newPivot = BookModule::create([
                    'book_id' => $newBook->id,
                    'module_id' => $sourcePivot->module_id,
                    'grid_module_id' => $sourcePivot->grid_module_id,
                    'module_sort_order' => $sourcePivot->module_sort_order,
                    'is_visible' => $sourcePivot->is_visible,
                ]);

                $pivotAttrs = $sourcePivot->getAttrsArray();
                if ($pivotAttrs !== []) {
                    $newPivot->setAttrs($pivotAttrs);
                }
            }

            return $newBook;
        });

        $auditLogService->record(
            $request->user(),
            'book.cloned',
            $cloned,
            "Cloned book '{$book->book_title}' ({$book->book_url}) -> '{$cloned->book_title}' ({$cloned->book_url})."
        );

        return $this->jsonSuccess(
            lexicon('msg_Book_Cloned', 'Book cloned successfully as a draft.'),
            $cloned->fresh()->load(['modules', 'attributes']),
            null,
            201
        );
    }

    /**
     * Create a new Book from one of 4 one-click Blank Core Book Blueprints,
     * attaching an existing shared baseline Grid (preventing grids table bloat).
     */
    public function createFromBlueprint(Request $request, AuditLogService $auditLogService): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_books', 'manage_pages', 'access_admin'],
            'msg_Book_Unauthorised',
            'Unauthorised access to Book Management.'
        );

        $validated = $request->validate([
            'blueprint' => ['required', 'string', 'in:full_width_showcase,two_column_sidebar,focused_boxed_reader,side_dock_workspace'],
            'book_title' => ['required', 'string', 'max:255'],
            'book_url' => ['nullable', 'string', 'max:255'],
        ]);

        $blueprints = [
            'full_width_showcase' => [
                'container_width' => 'w-full',
                'nav_orientation' => 'horizontal',
                'dock_edge' => 'left',
                'mobile_nav_mode' => 'drawer',
                'drawer_button_pos' => 'end',
                'drawer_open_edge' => 'right',
            ],
            'two_column_sidebar' => [
                'container_width' => 'max-w-container',
                'nav_orientation' => 'vertical',
                'dock_edge' => 'left',
                'mobile_nav_mode' => 'drawer',
                'drawer_button_pos' => 'start',
                'drawer_open_edge' => 'left',
            ],
            'focused_boxed_reader' => [
                'container_width' => 'max-w-container',
                'nav_orientation' => 'horizontal',
                'dock_edge' => 'left',
                'mobile_nav_mode' => 'bottom_bar',
                'drawer_button_pos' => 'end',
                'drawer_open_edge' => 'right',
            ],
            'side_dock_workspace' => [
                'container_width' => 'w-full',
                'nav_orientation' => 'dock',
                'dock_edge' => 'left',
                'mobile_nav_mode' => 'bottom_bar',
                'drawer_button_pos' => 'start',
                'drawer_open_edge' => 'left',
            ],
        ];

        $bookUrl = $this->normaliseBookUrl(
            $request->filled('book_url') ? (string) $validated['book_url'] : (string) $validated['book_title']
        );

        if ($this->isReservedBookUrl($bookUrl)) {
            return $this->jsonError(
                lexicon('msg_BookBuilder_ReservedUrl', 'That URL collides with a reserved system route prefix and cannot be used for a custom Book.'),
                422
            );
        }

        if (Book::where('book_url', $bookUrl)->exists()) {
            return $this->jsonError(
                lexicon('msg_BookBuilder_UrlTaken', 'That URL is already taken.'),
                422
            );
        }

        $baselineGridId = Grid::where('grid_title', 'Full Width')->value('id')
            ?? Grid::orderBy('id')->value('id');

        $book = Book::create([
            'book_title' => $validated['book_title'],
            'book_url' => $bookUrl,
            'is_published' => false,
            'grid_id' => $baselineGridId,
            'pack_slug' => null,
        ]);

        $book->setAttrs(array_merge(
            $blueprints[$validated['blueprint']],
            ['access_clearance' => 'public']
        ));

        $auditLogService->record(
            $request->user(),
            'book.created_from_blueprint',
            $book,
            "Created book '{$book->book_title}' ({$book->book_url}) from blueprint '{$validated['blueprint']}'."
        );

        return $this->jsonSuccess(
            lexicon('msg_Book_BlueprintCreated', 'Book created from blueprint successfully.'),
            $book->fresh()->load(['modules', 'attributes']),
            null,
            201
        );
    }

    /**
     * Normalise a raw book path or title into a clean leading-slash URL slug.
     */
    private function normaliseBookUrl(string $rawUrl): string
    {
        $slugPath = collect(explode('/', $rawUrl))
            ->map(fn (string $segment): string => Str::slug($segment))
            ->filter()
            ->implode('/');

        return ($rawUrl === '/' || $slugPath === '') ? '/' : '/'.$slugPath;
    }

    /**
     * Persist per-page layout flags and two-part Book Access Clearance into `book_attributes`.
     */
    private function syncBookAttributes(Book $book, Request $request, bool $isCreate): void
    {
        $defaults = Book::defaultLayoutAttributesForUrl((string) $book->book_url);
        $attrsToSave = [];

        foreach (array_keys(Book::LAYOUT_FLAG_RULES) as $flagKey) {
            if ($request->filled($flagKey)) {
                $attrsToSave[$flagKey] = trim((string) $request->input($flagKey));
            } elseif ($isCreate || $book->getAttr($flagKey) === null) {
                $attrsToSave[$flagKey] = $defaults[$flagKey];
            }
        }

        if ($request->has('access_clearance') || $isCreate || $book->getAttr('access_clearance') === null) {
            $audience = strtolower(trim((string) $request->input('access_clearance', '')));
            $attrsToSave['access_clearance'] = in_array($audience, Book::ACCESS_CLEARANCE_MODES, true)
                ? $audience
                : ($book->getAttr('access_clearance') ?: 'public');
        }

        $effectiveAudience = $attrsToSave['access_clearance'] ?? $book->accessClearance();

        if ($request->has('required_permission')) {
            $perm = trim((string) ($request->input('required_permission') ?? ''));
            if ($perm !== '' && $effectiveAudience !== 'guest') {
                $attrsToSave['required_permission'] = $perm;
            } else {
                $book->removeAttr('required_permission');
            }
        } elseif ($effectiveAudience === 'guest') {
            $book->removeAttr('required_permission');
        }

        if ($attrsToSave !== []) {
            $book->setAttrs($attrsToSave);
        }
    }

    /**
     * Synchronise the modules attached to the book and persist their normalised
     * `book_module_attributes` (config overrides + two-part access clearance).
     */
    private function syncBookModules(Book $book, Request $request): void
    {
        $modulesInput = $request->input('modules', []);
        $selectedModuleIds = [];

        DB::transaction(function () use ($book, $modulesInput, &$selectedModuleIds): void {
            if (is_array($modulesInput)) {
                foreach ($modulesInput as $moduleId => $data) {
                    if (! is_array($data) || ! isset($data['selected']) || (string) $data['selected'] !== '1') {
                        continue;
                    }

                    $intModuleId = (int) $moduleId;
                    $selectedModuleIds[] = $intModuleId;

                    $bookModule = BookModule::updateOrCreate(
                        [
                            'book_id' => $book->id,
                            'module_id' => $intModuleId,
                        ],
                        [
                            'grid_module_id' => $data['grid_module_id'] ?? null,
                            'module_sort_order' => (int) ($data['module_sort_order'] ?? 0),
                            'is_visible' => filter_var($data['is_visible'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        ]
                    );

                    $attrs = [];
                    $payloads = $data['book_config'] ?? [];
                    if (is_array($payloads)) {
                        foreach ($payloads as $key => $val) {
                            $keyName = (string) $key;
                            if (in_array($keyName, BookModule::CLEARANCE_ATTRIBUTE_KEYS, true)) {
                                continue;
                            }
                            if (is_scalar($val) || $val === null) {
                                $stringVal = (string) ($val ?? '');
                                $attrs[$keyName] = $keyName === 'content' ? purify_html($stringVal) : $stringVal;
                            }
                        }
                    }

                    // Normalise two-part clearance (supporting legacy permission strings cleanly)
                    $rawClearance = trim((string) ($data['access_clearance'] ?? ''));
                    $rawPermission = trim((string) ($data['required_permission'] ?? ''));
                    $lowerClearance = strtolower($rawClearance);

                    if ($rawClearance === '') {
                        $attrs['access_clearance'] = 'public';
                    } elseif (in_array($lowerClearance, ['public', 'guest', 'auth'], true)) {
                        $attrs['access_clearance'] = $lowerClearance;
                    } else {
                        $attrs['access_clearance'] = 'auth';
                        $rawPermission = $rawClearance;
                    }

                    if ($rawPermission !== '' && $attrs['access_clearance'] !== 'guest') {
                        $attrs['required_permission'] = $rawPermission;
                    }

                    $bookModule->syncAttrs($attrs);
                }
            }

            $pruneQuery = BookModule::where('book_id', $book->id);
            if ($selectedModuleIds !== []) {
                $pruneQuery->whereNotIn('module_id', $selectedModuleIds);
            }
            $pruneQuery->delete();
        });
    }
}
