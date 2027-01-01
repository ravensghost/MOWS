<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Models\Bulletin;
use App\Models\Folio;
use App\Models\Persona;
use App\Models\User;
use App\Services\ModuleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\View\View as ViewContract;

/**
 * Resolves and renders published CMS Books and public Persona biography pages
 * with server-side two-part Book and Module Access Clearance enforcement.
 */
class PortalController extends Controller
{
    public function __construct(
        protected ModuleService $moduleService
    ) {}

    /**
     * Display a published Book by its URL slug (or return BookResource JSON when requested).
     */
    public function showBook(Request $request, string $bookUrl = '/'): ViewContract|RedirectResponse|JsonResponse
    {
        $resolved = $this->resolvePublishedBook($request, Book::normaliseUrl($bookUrl));

        if ($resolved instanceof RedirectResponse || $resolved instanceof JsonResponse) {
            return $resolved;
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return $this->jsonSuccess(
                __('Book retrieved successfully.'),
                BookResource::make($resolved['book']),
            );
        }

        return view('book', $resolved);
    }

    /**
     * Display a Persona biography within the '/bio' Book layout.
     */
    public function showBio(Request $request, Persona $persona): ViewContract|RedirectResponse|JsonResponse
    {
        $resolved = $this->resolvePublishedBook($request, '/bio', 'public_label_Bio');

        if ($resolved instanceof RedirectResponse || $resolved instanceof JsonResponse) {
            return $resolved;
        }

        $persona->load([
            'user',
            'lineageCatalogue',
            'insignia' => static function ($query): void {
                $query->where('is_visible', true)->with([
                    'insigniaCatalogue' => static function ($q): void {
                        $q->where('is_visible', true);
                    },
                ]);
            },
            'assignment' => static function ($query): void {
                $query->where('is_visible', true)->with([
                    'division' => static function ($q): void {
                        $q->where('is_visible', true);
                    },
                ]);
            },
            'candidatePetition.entries.metadata',
            'chronologicalRegisters.distinction',
            'chronologicalRegisters.authorisingUser',
            'attributes',
        ]);

        $isModerationLocked = $persona->attributes
            ->firstWhere('attribute_key', 'moderation_locked')
            ?->attribute_value === '1';

        if ($isModerationLocked && ! (auth()->check() && auth()->user()->can('manage_content_reports'))) {
            abort(403, lexicon('msg_Persona_ModerationLocked', 'This persona profile is currently locked pending moderation review.'));
        }

        View::share('persona', $persona);
        $resolved['persona'] = $persona;

        return view('book', $resolved);
    }

    /**
     * Resolve a published Book, enforce two-part Book & Module Access Clearance,
     * and build the view payload.
     *
     * @return array<string, mixed>|RedirectResponse|JsonResponse
     */
    protected function resolvePublishedBook(
        Request $request,
        string $bookUrl,
        ?string $fallbackBookKey = null
    ): array|RedirectResponse|JsonResponse {
        $book = Book::forUrl($bookUrl)
            ->publishedWithLayout()
            ->firstOrFail();

        $user = $request->user();
        $access = $book->evaluateAccessFor($user instanceof User ? $user : null);

        if (! $access['allowed']) {
            return $this->handleBookAccessDenied($request, $access['reason']);
        }

        $moduleService = $this->moduleService;

        $filteredModules = ($book->modules ?? collect())->filter(static function ($module) use ($moduleService): bool {
            if (! ($module->pivot->is_visible ?? true)) {
                return false;
            }

            return $moduleService->canViewModule($module);
        })->values();

        $book->setRelation('modules', $filteredModules);

        $lookupUrl = Book::normaliseUrl($book->book_url);
        $cachedLinks = Cache::get('table_of_contents_all_array');

        if (is_array($cachedLinks)) {
            $matchedLink = collect($cachedLinks)->firstWhere('destination_url', $lookupUrl);
            $navKey = is_array($matchedLink)
                ? ($matchedLink['translation_code_key'] ?? null)
                : ($matchedLink->translation_code_key ?? null);
        } else {
            $navKey = Cache::remember('nav_key_'.md5($lookupUrl), 3600, static function () use ($lookupUrl): mixed {
                return DB::table('table_of_contents')
                    ->where('destination_url', $lookupUrl)
                    ->value('translation_code_key');
            });
        }

        $defaultKey = $fallbackBookKey ?? ('public_label_'.($book->book_url === '/' ? 'Landing' : Str::studly(basename($book->book_url))));
        $bookKey = $navKey ?: $defaultKey;

        $moduleTokens = $filteredModules->pluck('module_token')->toArray();

        $bulletins = null;
        if (! empty(array_intersect(['bulletins', 'module_bulletins', 'news'], $moduleTokens))) {
            $bulletins = Bulletin::with([
                'author' => static fn ($q) => $q->without(['roles'])->select('id', 'name'),
            ])
                ->orderBy('published_at', 'desc')
                ->take(5)
                ->get();
        }

        $folios = null;
        if (! empty(array_intersect(['folios', 'module_folios', 'folio', 'posts'], $moduleTokens))) {
            $folios = Folio::with('activePersona:id,persona_name,primary_portrait_url')
                ->where('folio_status', 'published')
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();
        }

        return [
            'book' => $book,
            'navKey' => $navKey,
            'bookKey' => $bookKey,
            'bulletins' => $bulletins,
            'newsItems' => $bulletins,
            'folios' => $folios,
            'storyPosts' => $folios,
        ];
    }

    /**
     * Handle denied two-part Book Access Clearance consistently across browser and AJAX requests.
     */
    protected function handleBookAccessDenied(Request $request, string $reason): RedirectResponse|JsonResponse
    {
        if ($reason === 'auth_required') {
            $message = lexicon('msg_Book_AuthRequired', 'Please sign in to view this page.');

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($message, 403, null, route('login', absolute: false));
            }

            return redirect()->guest(route('login', absolute: false))
                ->with('open_auth_modal', 'login');
        }

        if ($reason === 'guest_required') {
            $message = lexicon('msg_Book_GuestOnly', 'This page is only available to guests.');

            if ($request->expectsJson() || $request->ajax()) {
                return $this->jsonError($message, 403, null, route('dashboard', absolute: false));
            }

            return redirect()->to(route('dashboard', absolute: false));
        }

        $message = lexicon('msg_Book_ClearanceDenied', 'You do not have the required access clearance to view this page.');

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonError($message, 403);
        }

        abort(403, $message);
    }
}
