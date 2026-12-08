<?php

namespace Tests\Feature;

use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MediaUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.default' => 's3']);
        Storage::fake('s3');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function allowedFiles(): array
    {
        return [
            'image' => ['photo.png', 'image/png'],
            'pdf' => ['doc.pdf', 'application/pdf'],
            'audio' => ['song.mp3', 'audio/mpeg'],
            'video' => ['clip.mp4', 'video/mp4'],
        ];
    }

    #[DataProvider('allowedFiles')]
    public function test_anyone_can_upload_allowed_file_types(string $name, string $mime): void
    {
        $response = $this->postJson(route('api.v1.media.store'), [
            'file' => UploadedFile::fake()->create($name, 100, $mime),
        ]);

        $media = Media::firstOrFail();

        $response->assertCreated()
            ->assertJsonPath('data.id', $media->id)
            ->assertJsonPath('data.name', $name)
            ->assertJsonPath('data.mime_type', $mime)
            ->assertJsonPath('data.url', route('media.show', $media));

        Storage::disk('s3')->assertExists($media->path);
    }

    public function test_file_is_required(): void
    {
        $this->postJson(route('api.v1.media.store'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_files_larger_than_ten_megabytes_are_rejected(): void
    {
        $this->postJson(route('api.v1.media.store'), [
            'file' => UploadedFile::fake()->create('big.mp4', 10241, 'video/mp4'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('media', 0);
    }

    public function test_file_of_exactly_ten_megabytes_is_accepted(): void
    {
        $this->postJson(route('api.v1.media.store'), [
            'file' => UploadedFile::fake()->create('ok.mp4', 10240, 'video/mp4'),
        ])->assertCreated();
    }

    public function test_disallowed_file_types_are_rejected(): void
    {
        $this->postJson(route('api.v1.media.store'), [
            'file' => UploadedFile::fake()->create('script.php', 1, 'application/x-php'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->postJson(route('api.v1.media.store'), [
            'file' => UploadedFile::fake()->create('image.svg', 1, 'image/svg+xml'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('media', 0);
    }
}
