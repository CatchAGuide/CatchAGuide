<?php

namespace Tests\Unit\Services;

use App\Services\Media\PublicImageFilename;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Tests\TestCase;

class PublicImageFilenameTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    /**
     * A real file on disk: UploadedFile::fake() derives its MIME type from the
     * client name, which is exactly the trust this class must not rely on.
     */
    private function upload(string $contents, string $clientName): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $clientName, null, null, true);
    }

    private function pngBytes(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    public function test_extension_comes_from_content_not_the_client_name(): void
    {
        $name = PublicImageFilename::make($this->upload($this->pngBytes(), 'shell.php'));

        $this->assertStringEndsWith('.png', $name);
        $this->assertStringNotContainsString('shell', $name);
        $this->assertStringNotContainsString('.php', $name);
    }

    public function test_php_source_disguised_as_jpeg_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PublicImageFilename::make($this->upload("<?php echo 'pwned'; ?>\n", 'avatar.jpg'));
    }

    public function test_names_are_unique(): void
    {
        $a = PublicImageFilename::make($this->upload($this->pngBytes(), 'a.png'));
        $b = PublicImageFilename::make($this->upload($this->pngBytes(), 'a.png'));

        $this->assertNotSame($a, $b);
        $this->assertMatchesRegularExpression('/^\d+_[A-Za-z0-9]{16}\.png$/', $a);
    }
}
