<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Resources\BookResource;
use App\Http\Resources\ThematicBindingResource;
use App\Models\Book;
use App\Models\Module;
use App\Models\RouteAlias;
use App\Models\TableOfContent;
use App\Models\ThematicBinding;
use App\Observers\ModuleObserver;
use App\Observers\RouteAliasObserver;
use App\Observers\TableOfContentObserver;
use App\Observers\ThematicBindingObserver;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SiteBuilderResourcesAndObserversTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function book_and_thematic_binding_resources_format_iso_dates_and_typed_flags(): void
    {
        $timestamp = Carbon::parse('2027-01-01T12:00:00Z');

        $book = new Book([
            'book_title' => 'Overview',
            'book_url' => 'overview',
            'is_published' => true,
        ]);
        $book->id = 10;
        $book->created_at = $timestamp;
        $book->updated_at = $timestamp;

        $bookPayload = BookResource::make($book)->toArray(Request::create('/api/v1/books'));
        $this->assertSame('/overview', $bookPayload['book_url']);
        $this->assertSame($timestamp->toIso8601String(), $bookPayload['updated_at']);
        $this->assertSame('default', $bookPayload['container_width']);

        $skin = new ThematicBinding([
            'binding_title' => 'Starlight',
            'directory_name' => 'starlight',
            'package_version' => '1.0.0',
            'is_active' => true,
            'is_global_default' => false,
            'header_show_banner' => true,
            'header_show_logo' => false,
            'header_show_title' => true,
        ]);
        $skin->id = 3;
        $skin->created_at = $timestamp;
        $skin->updated_at = $timestamp;

        $skinPayload = ThematicBindingResource::make($skin)->toArray(Request::create('/api/v1/skins'));
        $this->assertTrue($skinPayload['header_show_banner']);
        $this->assertFalse($skinPayload['header_show_logo']);
        $this->assertTrue($skinPayload['header_show_title']);
        $this->assertSame($timestamp->toIso8601String(), $skinPayload['updated_at']);
    }

    #[Test]
    public function site_builder_observers_invalidate_expected_cache_keys(): void
    {
        Cache::put('modules_manifest', ['cached' => true]);
        (new ModuleObserver)->saved(new Module);
        $this->assertFalse(Cache::has('modules_manifest'));

        Cache::put('table_of_contents_all_array', ['cached' => true]);
        (new TableOfContentObserver)->saved(new TableOfContent);
        $this->assertFalse(Cache::has('table_of_contents_all_array'));

        Cache::put('skin_default', ['directory_name' => 'default']);
        (new ThematicBindingObserver)->saved(new ThematicBinding);
        $this->assertFalse(Cache::has('skin_default'));

        Cache::put('route_aliases', ['cached' => true]);
        (new RouteAliasObserver)->saved(new RouteAlias);
        $this->assertFalse(Cache::has('route_aliases'));
    }
}
