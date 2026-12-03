<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_image_is_stored_and_served_publicly(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/images', ['file' => UploadedFile::fake()->image('cover.png', 20, 20)]);

        $response->assertCreated();
        $image = Image::sole();
        $this->assertSame($user->id, $image->user_id);
        Storage::disk('local')->assertExists($image->path);

        auth()->logout();
        $this->get("/api/images/{$image->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_image_is_stored_on_and_served_from_the_configured_disk(): void
    {
        config(['leadforms.images.disk' => 's3']);
        Storage::fake('s3');
        Storage::fake('local');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/images', ['file' => UploadedFile::fake()->image('cover.png', 20, 20)])
            ->assertCreated();

        $image = Image::sole();
        Storage::disk('s3')->assertExists($image->path);
        Storage::disk('local')->assertMissing($image->path);

        auth()->logout();
        $this->get("/api/images/{$image->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_non_image_upload_gets_422(): void
    {
        Storage::fake('local');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/images', ['file' => UploadedFile::fake()->create('page.svg', 10, 'image/svg+xml')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseEmpty('images');
    }

    public function test_guest_gets_401_on_upload(): void
    {
        $this->postJson('/api/images', ['file' => UploadedFile::fake()->image('a.png')])->assertUnauthorized();
    }
}
