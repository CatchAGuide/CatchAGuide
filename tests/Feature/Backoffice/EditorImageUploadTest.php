<?php

namespace Tests\Feature\Backoffice;

use App\Contracts\Storage\ObjectStorageInterface;
use App\Models\Employee;
use App\Services\Media\EditorImageUploadService;
use App\Services\Media\MediaWriteStorageResolver;
use App\Services\Media\WebpMediaProcessor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Image upload from the admin WYSIWYG editor (RichEditor / Jodit → EditorImageController). Storage is an
 * in-memory fake: the local .env may point at the real bucket, and tests must never write there.
 */
class EditorImageUploadTest extends TestCase
{
    use DatabaseTransactions;

    private ObjectStorageInterface $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = new class implements ObjectStorageInterface
        {
            public array $files = [];

            public function exists(string $path): bool { return isset($this->files[$path]); }
            public function read(string $path): string { return $this->files[$path]; }
            public function url(string $path): string { return 'https://cdn.test/'.$path; }
            public function write(string $path, string $contents, array $options = []): bool { $this->files[$path] = $contents; return true; }
            public function delete(string $path): bool { unset($this->files[$path]); return true; }
            public function deleteMany(array $paths): void { foreach ($paths as $p) { unset($this->files[$p]); } }
            public function makeDirectory(string $path): bool { return true; }
        };
        $this->app->instance(MediaWriteStorageResolver::class, new MediaWriteStorageResolver($this->storage, $this->storage));

        config(['backoffice.enabled' => true, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
    }

    private function signIn(): void
    {
        $this->actingAs(Employee::factory()->create(['name' => 'Upload '.Str::random(6)]), 'employees');
    }

    public function test_upload_in_both_shells_stores_a_scaled_webp_with_a_readable_name(): void
    {
        $this->signIn();

        foreach (['backoffice', 'admin'] as $shell) {
            $response = $this->post("/{$shell}/editor/images", [
                'files' => [UploadedFile::fake()->image('Hecht in Schweden (2).JPG', 3200, 2000)],
            ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('success', true);

            $file = $response->json('data.files.0');
            $this->assertMatchesRegularExpression('#^editor-images/\d{4}/\d{2}/hecht-in-schweden-2-[a-z0-9]{8}\.webp$#', $file['path']);
            $this->assertSame('https://cdn.test/'.$file['path'], $file['url']);
            $this->assertSame([1600, 1000], [$file['width'], $file['height']]);

            $stored = getimagesizefromstring($this->storage->files[$file['path']]);
            $this->assertSame([1600, 1000], [$stored[0], $stored[1]]);
            $this->assertSame('image/webp', $stored['mime']);
        }
    }

    public function test_several_images_at_once_and_small_images_are_not_upscaled(): void
    {
        $this->signIn();

        $response = $this->post('/backoffice/editor/images', [
            'files' => [UploadedFile::fake()->image('Äsche.png', 800, 600), UploadedFile::fake()->image('zander.webp', 1200, 900)],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertCount(2, $response->json('data.files'));
        $this->assertStringContainsString('/aesche-', $response->json('data.files.0.path'));
        $this->assertSame([800, 600], [$response->json('data.files.0.width'), $response->json('data.files.0.height')]);
        $this->assertCount(2, $this->storage->files);
    }

    public function test_unsupported_files_answer_with_the_editor_envelope_and_store_nothing(): void
    {
        $this->signIn();

        foreach ([
            UploadedFile::fake()->image('anim.gif', 100, 100),
            UploadedFile::fake()->create('logo.svg', 2, 'image/svg+xml'),
            UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf'),
        ] as $file) {
            $this->post('/backoffice/editor/images', ['files' => [$file]], ['Accept' => 'application/json'])
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('data.messages.0', __('admin.rich_editor.upload_type'));
        }

        $this->post('/backoffice/editor/images', [], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('data.messages.0', __('admin.rich_editor.upload_none'));

        config(['media_storage.editor_images.max_files' => 1]);
        $this->post('/backoffice/editor/images', [
            'files' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('success', false);

        $this->assertSame([], $this->storage->files);
    }

    public function test_guests_cannot_upload(): void
    {
        $this->post('/backoffice/editor/images', ['files' => [UploadedFile::fake()->image('x.jpg')]], ['Accept' => 'application/json'])
            ->assertUnauthorized();
        $this->assertSame([], $this->storage->files);
    }

    public function test_readable_names_and_processor_options_do_not_leak(): void
    {
        $this->assertSame('hecht-in-schweden-2', EditorImageUploadService::readableName('Hecht in Schweden (2).JPG'));
        $this->assertSame('ueberschrift-aesche', EditorImageUploadService::readableName('Überschrift Äsche.png'));
        $this->assertSame('image', EditorImageUploadService::readableName('%%%.jpg'));

        // withMaxWidth()/keepingFilename() return copies: the shared processor keeps hashing names, unscaled.
        $processor = app(WebpMediaProcessor::class);
        $processor->withMaxWidth(100)->keepingFilename();
        $path = $processor->process(UploadedFile::fake()->image('big.jpg', 900, 300), 'x', 'big', 80, null, $this->storage);
        $this->assertMatchesRegularExpression('#^x/[a-f0-9]{32}\.webp$#', $path);
        $this->assertSame(900, getimagesizefromstring($this->storage->files[$path])[0]);
    }

    public function test_the_admin_layout_gives_the_editor_the_upload_url(): void
    {
        $this->signIn();

        $this->get('/backoffice/faq/create/home')->assertOk()
            ->assertSee('data-upload-url="http://cag.local/backoffice/editor/images"', false);
        $this->get('/admin/faq/create/home')->assertOk()
            ->assertSee('data-upload-url="http://cag.local/admin/editor/images"', false);
    }
}
