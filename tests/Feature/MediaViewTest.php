<?php

namespace Tests\Feature;

use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaViewTest extends TestCase
{
    use RefreshDatabase;

    private const CONTENT = '0123456789abcdefghij';

    private Media $media;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        Storage::disk('s3')->put('media/test.mp4', self::CONTENT);

        $this->media = Media::factory()->create([
            'disk' => 's3',
            'path' => 'media/test.mp4',
            'original_name' => 'my video.mp4',
            'mime_type' => 'video/mp4',
            'size' => strlen(self::CONTENT),
        ]);
    }

    public function test_file_is_served_publicly_without_authentication(): void
    {
        $response = $this->get(route('media.show', $this->media));

        $response->assertOk()
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Length', (string) strlen(self::CONTENT))
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertSame(self::CONTENT, $response->streamedContent());
    }

    public function test_partial_content_is_served_for_range_requests(): void
    {
        $response = $this->get(route('media.show', $this->media), ['Range' => 'bytes=5-9']);

        $response->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 5-9/20')
            ->assertHeader('Content-Length', '5');

        $this->assertSame('56789', $response->streamedContent());
    }

    public function test_open_ended_and_suffix_ranges_are_supported(): void
    {
        $open = $this->get(route('media.show', $this->media), ['Range' => 'bytes=15-']);
        $this->assertSame('fghij', $open->streamedContent());

        $suffix = $this->get(route('media.show', $this->media), ['Range' => 'bytes=-3']);
        $this->assertSame('hij', $suffix->streamedContent());
    }

    public function test_unsatisfiable_range_returns_416(): void
    {
        $this->get(route('media.show', $this->media), ['Range' => 'bytes=100-200'])
            ->assertStatus(416)
            ->assertHeader('Content-Range', 'bytes */20');
    }

    public function test_unknown_media_returns_404(): void
    {
        $this->getJson('/api/files/'.fake()->uuid())->assertNotFound();
    }

    public function test_missing_object_in_bucket_returns_404(): void
    {
        Storage::disk('s3')->delete('media/test.mp4');

        $this->getJson(route('media.show', $this->media))->assertNotFound();
    }
}
