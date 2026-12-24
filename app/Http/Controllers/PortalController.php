<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Bulletin;
use App\Models\Folio;
use App\Models\Persona;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\View\View as ViewContract;

/**
 * Resolves and renders published CMS Books and public Persona biography pages.
 */
class PortalController extends Controller
{
    /**
     * Display a published Book by its URL slug.
     */
    public function showBook(string $bookUrl = '/'): ViewContract
    {
        $payload = $this->resolvePublishedBook(Book::normaliseUrl($bookUrl));

        return view('book', $payload);
    }

    /**
     * Display a Persona biography within the '/bio' Book layout.
     */
    public function showBio(Persona $persona): ViewContract
    {
        $payload = $this->resolvePublishedBook('/bio', 'public_label_Bio');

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
        $payload['persona'] = $persona;

        return view('book', $payload);
    }

    /**
     * Resolve a published Book, filter its modules by user clearance, and build the view payload.
     *
     * @return array<string, mixed>
     */
    protected function resolvePublishedBook(string $bookUrl, ?string $fallbackBookKey = null): array
    {
        $book = Book::forUrl($bookUrl)
            ->publishedWithLayout()
            ->firstOrFail();

        $user = auth()->user();

        $filteredModules = ($book->modules ?? collect())->filter(static function ($module) use ($user): bool {
            if (! ($module->pivot->is_visible ?? true)) {
                return false;
            }

            $required = $module->pivot->access_clearance;

            if (empty($required)) {
                return true;
            }

            return $user ? $user->can($required) : false;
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
                'author' => static fn ($q) => $q->without(['attributes', 'roles'])->select('id', 'name'),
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
}
