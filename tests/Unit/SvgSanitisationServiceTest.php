<?php

namespace Tests\Unit;

use App\Services\SvgSanitisationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests for App\Services\SvgSanitisationService.
 */
class SvgSanitisationServiceTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    private SvgSanitisationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new SvgSanitisationService();
    }

    #[Test]
    public function clean_svg_markup_is_preserved(): void
    {
        $rawSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" fill="#3b82f6"/></svg>';

        $clean = $this->service->sanitiseString($rawSvg);

        $this->assertStringContainsString('<svg', $clean);
        $this->assertStringContainsString('<circle', $clean);
        $this->assertStringContainsString('#3b82f6', $clean);
    }

    #[Test]
    public function xss_scripts_and_inline_event_handlers_are_stripped(): void
    {
        $dirtySvg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" onload="alert('xss')" viewBox="0 0 24 24">
    <script>alert('steal')</script>
    <rect width="24" height="24" onclick="evil()" fill="#111827"/>
    <a href="javascript:alert(1)"><text x="2" y="12">Click</text></a>
</svg>
SVG;

        $clean = $this->service->sanitiseString($dirtySvg);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onload', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringContainsString('<rect', $clean);
    }

    #[Test]
    public function xxe_doctype_and_entity_declarations_are_rejected(): void
    {
        $xxeSvg = <<<'SVG'
<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
<svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>
SVG;

        try {
            $this->service->sanitiseString($xxeSvg, 'asset');
            $this->fail('Expected ValidationException for XXE payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('asset', $exception->errors());
        }
    }

    #[Test]
    public function malformed_xml_is_rejected_with_validation_exception(): void
    {
        $malformed = '<svg xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10"></svg>';

        try {
            $this->service->sanitiseString($malformed, 'file');
            $this->fail('Expected ValidationException for malformed XML.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }
    }

    #[Test]
    public function empty_string_and_non_svg_root_elements_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->sanitiseString('   ');
    }

    #[Test]
    public function non_svg_xml_root_element_is_rejected(): void
    {
        $htmlXml = '<html><body><p>Not an SVG</p></body></html>';

        try {
            $this->service->sanitiseString($htmlXml, 'upload');
            $this->fail('Expected ValidationException for non-SVG root element.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('upload', $exception->errors());
        }
    }

    #[Test]
    public function is_svg_detects_extension_and_mime_type(): void
    {
        $svgByExtension = UploadedFile::fake()->create('emblem.svg', 1, 'image/svg+xml');
        $pngFile = UploadedFile::fake()->create('banner.png', 1, 'image/png');

        $this->assertTrue($this->service->isSvg($svgByExtension));
        $this->assertFalse($this->service->isSvg($pngFile));
    }

    #[Test]
    public function sanitise_directory_recursively_cleans_svg_files_in_place(): void
    {
        $tempDir = storage_path('framework/testing/svg_unit_' . uniqid());
        $nestedDir = $tempDir . '/icons';
        File::makeDirectory($nestedDir, 0755, true);

        try {
            $dirtySvg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="10" height="10"/></svg>';
            $svgPath = $nestedDir . '/badge.svg';
            $txtPath = $tempDir . '/readme.txt';

            File::put($svgPath, $dirtySvg);
            File::put($txtPath, 'unchanged');

            $count = $this->service->sanitiseDirectory($tempDir, 'skin_package');

            $this->assertSame(1, $count);
            $this->assertStringNotContainsString('<script', (string) File::get($svgPath));
            $this->assertStringContainsString('<rect', (string) File::get($svgPath));
            $this->assertSame('unchanged', (string) File::get($txtPath));
        } finally {
            File::deleteDirectory($tempDir);
        }
    }
}