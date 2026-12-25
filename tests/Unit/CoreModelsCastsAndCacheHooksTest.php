<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Module;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Verifies booted() cache-invalidation hooks on Core Eloquent models
 * and Lexicon-backed error messages on LoginRequest.
 */
class CoreModelsCastsAndCacheHooksTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function thematic_binding_flushes_skin_caches_on_save_and_delete(): void
    {
        Cache::forever(ThematicBinding::CACHE_KEY, ['directory_name' => 'cached']);
        Cache::forever(ThematicBinding::LEGACY_CACHE_KEY, ['directory_name' => 'cached']);

        $binding = ThematicBinding::create([
            'binding_title' => 'Cache Hook Skin',
            'directory_name' => 'cache-hook-skin',
            'package_version' => '1.0.0',
            'is_active' => true,
            'is_global_default' => false,
        ]);

        $this->assertFalse(Cache::has(ThematicBinding::CACHE_KEY));
        $this->assertFalse(Cache::has(ThematicBinding::LEGACY_CACHE_KEY));

        Cache::forever(ThematicBinding::CACHE_KEY, ['directory_name' => 'cached-again']);
        Cache::forever(ThematicBinding::LEGACY_CACHE_KEY, ['directory_name' => 'cached-again']);

        $binding->delete();

        $this->assertFalse(Cache::has(ThematicBinding::CACHE_KEY));
        $this->assertFalse(Cache::has(ThematicBinding::LEGACY_CACHE_KEY));
    }

    #[Test]
    public function table_of_content_parameter_flushes_group_label_cache_on_save_and_delete(): void
    {
        Cache::forever(TableOfContentParameter::CACHE_KEY, ['Public' => 'label_Test']);

        $param = TableOfContentParameter::create([
            'parameter_mode' => 'group',
            'parameter_value' => 'CacheHookGroup',
            'parameter_title' => 'label_TableOfContents_CacheHookGroup',
            'parameter_sort_order' => 999,
        ]);

        $this->assertFalse(Cache::has(TableOfContentParameter::CACHE_KEY));

        Cache::forever(TableOfContentParameter::CACHE_KEY, ['Public' => 'label_Test']);

        $param->delete();

        $this->assertFalse(Cache::has(TableOfContentParameter::CACHE_KEY));
    }

    #[Test]
    public function module_flushes_manifest_caches_on_save_and_delete(): void
    {
        Cache::forever(Module::CACHE_KEY, ['cached' => true]);
        Cache::forever(Module::LEGACY_CACHE_KEY, ['cached' => true]);

        $module = Module::create([
            'module_title' => 'Cache Hook Module',
            'module_token' => 'cache_hook_module',
            'module_default_settings' => ['limit' => 5],
        ]);

        $this->assertFalse(Cache::has(Module::CACHE_KEY));
        $this->assertFalse(Cache::has(Module::LEGACY_CACHE_KEY));

        Cache::forever(Module::CACHE_KEY, ['cached' => true]);
        Cache::forever(Module::LEGACY_CACHE_KEY, ['cached' => true]);

        $module->delete();

        $this->assertFalse(Cache::has(Module::CACHE_KEY));
        $this->assertFalse(Cache::has(Module::LEGACY_CACHE_KEY));
    }

    #[Test]
    public function login_request_returns_lexicon_messages_for_failed_auth_and_throttle(): void
    {
        $request = LoginRequest::create('/login', 'POST', [
            'email' => 'missing-user@example.test',
            'password' => 'wrong-password',
        ]);
        $request->server->set('REMOTE_ADDR', '127.0.0.1');

        RateLimiter::clear($request->throttleKey());

        try {
            $request->authenticate();
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertSame(
                'These credentials do not match our records.',
                $errors['email'][0] ?? null
            );
        }

        // Hit the limiter up to the threshold and verify the Lexicon throttle message
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::hit($request->throttleKey());
        }

        try {
            $request->ensureIsNotRateLimited();
            $this->fail('Expected throttle ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertStringContainsString('Too many login attempts.', $errors['email'][0] ?? '');
            $this->assertStringNotContainsString(':seconds', $errors['email'][0] ?? '');
        } finally {
            RateLimiter::clear($request->throttleKey());
        }
    }
}
