<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminModuleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public static function protectedRoutes(): array
    {
        return [
            'shipments' => ['admin.shipments.index'],
            'shipments create' => ['admin.shipments.create'],
            'partners' => ['admin.partners.index'],
            'carriers' => ['admin.carriers.index'],
            'careers' => ['admin.careers.index'],
            'career applications' => ['admin.career-applications.index'],
            'posts' => ['admin.posts.index'],
            'blog categories' => ['admin.categories.index'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_plain_registered_user_is_forbidden(string $route): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->actingAs(User::factory()->create())
            ->get(route($route))
            ->assertForbidden();
    }

    #[DataProvider('protectedRoutes')]
    public function test_admin_can_access(string $route): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get(route($route))
            ->assertOk();
    }

    public function test_plain_user_cannot_create_a_post(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->actingAs(User::factory()->create())
            ->post(route('admin.posts.store'), ['title' => 'x', 'content' => '<script>alert(1)</script>'])
            ->assertForbidden();

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_editor_can_manage_posts_but_not_careers_or_shipments(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $editor = User::factory()->create();
        $editor->assignRole('editor');

        $this->actingAs($editor)->get(route('admin.posts.index'))->assertOk();
        $this->actingAs($editor)->get(route('admin.career-applications.index'))->assertForbidden();
        $this->actingAs($editor)->get(route('admin.shipments.index'))->assertForbidden();
    }

    public function test_leadership_order_and_header_require_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('admin.leadership.update-header'), [])
            ->assertForbidden();
    }
}
