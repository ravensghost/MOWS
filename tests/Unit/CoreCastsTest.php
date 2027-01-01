<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Casts\EncryptedConfigCast;
use App\Models\Casts\HexColorWithAlphaCast;
use App\Models\Casts\NormalisedUrlCast;
use App\Models\Configuration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CoreCastsTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function hex_color_with_alpha_cast_normalises_shorthand_and_rejects_invalid(): void
    {
        $cast = new HexColorWithAlphaCast;
        $model = new class extends Model {};

        $this->assertSame('#AABBCCFF', $cast->set($model, 'color', '#abc', []));
        $this->assertSame('#AABBCC88', $cast->set($model, 'color', '#abc8', []));
        $this->assertSame('#112233FF', $cast->set($model, 'color', '#112233', []));
        $this->assertSame('#11223344', $cast->get($model, 'color', '11223344', []));
        $this->assertNull($cast->get($model, 'color', null, []));

        $this->expectException(InvalidArgumentException::class);
        $cast->set($model, 'color', 'not-a-color', []);
    }

    #[Test]
    public function normalised_url_cast_enforces_leading_slash_for_internal_paths(): void
    {
        $cast = new NormalisedUrlCast;
        $model = new class extends Model {};

        $this->assertSame('/books/overview', $cast->set($model, 'url', 'books/overview', []));
        $this->assertSame('/', $cast->set($model, 'url', '', []));
        $this->assertSame('https://example.com/path', $cast->set($model, 'url', 'https://example.com/path', []));
        $this->assertSame('#section', $cast->set($model, 'url', '#section', []));
        $this->assertNull($cast->get($model, 'url', null, []));
    }

    #[Test]
    public function encrypted_config_cast_encrypts_only_secret_tokens(): void
    {
        $cast = new EncryptedConfigCast;
        $model = new Configuration;

        $plain = $cast->set($model, 'configuration_payload', 'hello-world', [
            'configuration_token' => 'site_title',
        ]);
        $this->assertSame('hello-world', $plain);

        $encrypted = $cast->set($model, 'configuration_payload', 'top-secret-value', [
            'configuration_token' => 'oauth_client_secret',
        ]);
        $this->assertNotSame('top-secret-value', $encrypted);
        $this->assertSame('top-secret-value', Crypt::decryptString((string) $encrypted));
        $this->assertSame('top-secret-value', $cast->get($model, 'configuration_payload', $encrypted, [
            'configuration_token' => 'oauth_client_secret',
        ]));
    }
}
