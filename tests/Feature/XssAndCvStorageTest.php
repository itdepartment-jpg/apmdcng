<?php

namespace Tests\Feature;

use App\Models\Career;
use App\Models\CareerApplication;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class XssAndCvStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function category(): Category
    {
        return Category::create(['name' => 'News', 'slug' => 'news']);
    }

    private function career(): Career
    {
        return Career::create([
            'title' => 'Logistics Officer',
            'department' => 'Operations',
            'location' => 'Lagos',
            'employment_type' => 'Full-time',
            'description' => 'Role',
            'responsibilities' => 'Things',
            'requirements' => 'Skills',
            'status' => 'Open',
        ]);
    }

    public function test_post_content_is_sanitized_when_saved(): void
    {
        $category = $this->category();

        $this->actingAs($this->admin())
            ->post(route('admin.posts.store'), [
                'title' => 'Hello',
                'content' => '<p>Safe</p><script>alert(1)</script><img src="/x.png" onerror="alert(2)">',
                'category_id' => $category->id,
                'status' => 'draft',
            ])
            ->assertSessionHasNoErrors();

        $content = Post::firstOrFail()->content;

        $this->assertStringContainsString('<p>Safe</p>', $content);
        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('onerror', $content);
    }

    public function test_existing_unsafe_post_content_is_sanitized_on_the_public_page(): void
    {
        $post = Post::create([
            'title' => 'Old post',
            'slug' => 'old-post',
            'content' => '<p>Visible text</p><script>alert("xss")</script>',
            'category_id' => $this->category()->id,
            'author_id' => User::factory()->create()->id,
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $this->get(route('news.show', $post->slug))
            ->assertOk()
            ->assertSee('Visible text')
            ->assertDontSee('alert("xss")', false);
    }

    public function test_uploaded_cv_is_stored_privately(): void
    {
        $career = $this->career();

        $this->post(route('career.apply.store', $career), [
            'full_name' => 'Ada Obi',
            'email' => 'ada@example.com',
            'phone' => '08000000000',
            'cv' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $path = CareerApplication::firstOrFail()->cv_path;

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_cv_download_requires_the_manage_careers_permission(): void
    {
        $application = $this->applicationWithCv();

        $this->get(route('admin.career-applications.cv', $application))
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.career-applications.cv', $application))
            ->assertForbidden();
    }

    public function test_admin_can_download_cv(): void
    {
        $application = $this->applicationWithCv();

        $this->actingAs($this->admin())
            ->get(route('admin.career-applications.cv', $application))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_deleting_an_application_removes_its_cv(): void
    {
        $application = $this->applicationWithCv();

        $this->actingAs($this->admin())
            ->delete(route('admin.career-applications.destroy', $application));

        Storage::disk('local')->assertMissing($application->cv_path);
    }

    public function test_migration_moves_public_cvs_to_private_storage(): void
    {
        Storage::disk('public')->put('applications/old.pdf', 'pdf-bytes');

        $migration = require database_path('migrations/2026_12_18_000001_move_career_cvs_to_private_storage.php');
        $migration->up();

        Storage::disk('public')->assertMissing('applications/old.pdf');
        $this->assertSame('pdf-bytes', Storage::disk('local')->get('applications/old.pdf'));
    }

    private function applicationWithCv(): CareerApplication
    {
        Storage::disk('local')->put('applications/cv.pdf', 'pdf-bytes');

        return CareerApplication::create([
            'career_id' => $this->career()->id,
            'full_name' => 'Ada Obi',
            'email' => 'ada@example.com',
            'phone' => '08000000000',
            'cv_path' => 'applications/cv.pdf',
            'status' => 'New',
        ]);
    }
}
