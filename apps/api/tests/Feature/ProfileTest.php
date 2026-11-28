<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_account_details_and_interface_preferences_are_owner_only(): void
    {
        $this->patchJson('/api/v1/me', ['name' => 'Guest update'])->assertUnauthorized();
        $student = $this->demoAccount('student');
        $this->assertSame('Shanuli Tasindi', $student->name);
        $teacher = $this->demoAccount('teacher');
        $this->assertSame('Sarath C. Pathirana', $teacher->name);
        $this->actingAs($student)
            ->patchJson('/api/v1/me', [
                'name' => 'Shanuli T.',
                'bio' => 'I enjoy fractions.',
                'locale' => 'en',
                'theme' => 'dark',
                'email' => 'changed@example.com',
                'role' => 'admin',
                'avatar_key' => 'other-user-photo.png',
            ])
            ->assertOk()
            ->assertJsonPath('name', 'Shanuli T.')
            ->assertJsonPath('bio', 'I enjoy fractions.')
            ->assertJsonPath('locale', 'en')
            ->assertJsonPath('theme', 'dark')
            ->assertJsonPath('email', $student->email)
            ->assertJsonPath('role', 'student')
            ->assertJsonPath('avatarUrl', null);
        $this->assertNull($student->fresh()->avatar_key);
        $this->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('user.theme', 'dark');
        $this->patchJson('/api/v1/me', ['locale' => 'fr', 'theme' => 'green'])
            ->assertUnprocessable()->assertJsonValidationErrors(['locale', 'theme']);
        $this->actingAs($teacher)->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('name', 'Sarath C. Pathirana')->assertJsonPath('bio', '');
    }

    public function test_profile_photos_are_private_and_replacement_cleans_up(): void
    {
        Storage::fake('local');
        $student = $this->demoAccount('student');
        $this->getJson('/api/v1/me/photo')->assertUnauthorized();
        $this->actingAs($student);
        $this->patchJson('/api/v1/me', ['theme' => 'dark'])->assertOk()->assertHeader('X-RateLimit-Remaining', '39');
        $this->postJson('/api/v1/me/photo', [
            'file' => UploadedFile::fake()->createWithContent('invalid.png', 'not a photo'),
        ])->assertUnprocessable();

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1cAAAAASUVORK5CYII=');
        $upload = fn () => $this->postJson('/api/v1/me/photo', [
            'file' => UploadedFile::fake()->createWithContent('avatar.png', $png),
        ])->assertOk();
        $url = $upload()->assertHeader('X-RateLimit-Remaining', '6')->json('avatarUrl');
        $previousKey = $student->fresh()->avatar_key;
        $this->assertNotNull($previousKey);
        Storage::disk('local')->assertExists($previousKey);
        $avatar = $this->actingAs($student->fresh())->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', $avatar->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $avatar->headers->get('Cache-Control'));
        $this->assertSame($png, $avatar->streamedContent());
        $this->actingAs($this->demoAccount('teacher'))->getJson($url)->assertNotFound();
        $this->actingAs($student);
        $this->assertNotSame($url, $upload()->json('avatarUrl'));
        Storage::disk('local')->assertMissing($previousKey);
        $activeKey = $student->fresh()->avatar_key;
        $this->deleteJson('/api/v1/me/photo')->assertOk()->assertJsonPath('avatarUrl', null);
        Storage::disk('local')->assertMissing($activeKey);
        $this->getJson('/api/v1/me/photo')->assertNotFound();
    }

    public function test_profile_migration_updates_original_demo_names_and_preserves_edited_names(): void
    {
        $student = $this->demoAccount('student');
        $teacher = $this->demoAccount('teacher');
        $student->update(['name' => 'සෙනුලි පෙරේරා']);
        $teacher->update(['name' => 'Teacher-edited name']);
        $migration = require database_path('migrations/2026_11_19_000003_add_account_profiles.php');

        $migration->down();
        $migration->up();

        $this->assertSame('Shanuli Tasindi', $student->fresh()->name);
        $this->assertSame('Teacher-edited name', $teacher->fresh()->name);
    }

    private function demoAccount(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
