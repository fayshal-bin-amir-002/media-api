<?php

namespace Tests\Feature;

use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaListTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_media_can_be_listed_publicly(): void
    {
        $older = Media::factory()->create(['created_at' => now()->subDay()]);
        $newer = Media::factory()->create(['created_at' => now()]);

        $this->getJson(route('api.v1.media.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('data.0.url', route('media.show', $newer))
            ->assertJsonStructure([
                'data' => [['id', 'name', 'mime_type', 'size', 'url', 'created_at']],
                'links',
                'meta',
            ]);
    }

    public function test_list_is_paginated(): void
    {
        Media::factory()->count(5)->create();

        $this->getJson(route('api.v1.media.index', ['per_page' => 2]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.per_page', 2);
    }

    public function test_per_page_is_capped_at_one_hundred(): void
    {
        $this->getJson(route('api.v1.media.index', ['per_page' => 1000]))
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100);
    }

    public function test_single_media_can_be_shown(): void
    {
        $media = Media::factory()->create();

        $this->getJson(route('api.v1.media.show', $media))
            ->assertOk()
            ->assertJsonPath('data.id', $media->id)
            ->assertJsonPath('data.name', $media->original_name)
            ->assertJsonPath('data.url', route('media.show', $media));
    }

    public function test_unknown_media_returns_404(): void
    {
        $this->getJson('/api/v1/files/'.fake()->uuid())->assertNotFound();
    }
}
