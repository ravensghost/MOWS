<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\LexiconTranslationLoader;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LexiconTranslationLoaderTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function loader_merges_file_lines_and_cached_database_overrides_as_plain_arrays(): void
    {
        $tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mows_lang_'.uniqid('', true);
        mkdir($tempDir.DIRECTORY_SEPARATOR.'en-gb', 0777, true);
        file_put_contents(
            $tempDir.DIRECTORY_SEPARATOR.'en-gb'.DIRECTORY_SEPARATOR.'lexicon.php',
            "<?php\nreturn ['greeting' => 'Hello', 'label_Site_Title' => 'Default'];\n"
        );

        Cache::put(LexiconTranslationLoader::CACHE_KEY_PREFIX.'en-gb', [
            'label_Site_Title' => 'Override Title',
        ]);

        try {
            $loader = new LexiconTranslationLoader(new Filesystem, $tempDir);
            $merged = $loader->load('en-gb', 'lexicon');

            $this->assertSame('Hello', $merged['greeting']);
            $this->assertSame('Override Title', $merged['label_Site_Title']);
        } finally {
            Cache::forget(LexiconTranslationLoader::CACHE_KEY_PREFIX.'en-gb');
            @unlink($tempDir.DIRECTORY_SEPARATOR.'en-gb'.DIRECTORY_SEPARATOR.'lexicon.php');
            @rmdir($tempDir.DIRECTORY_SEPARATOR.'en-gb');
            @rmdir($tempDir);
        }
    }
}
