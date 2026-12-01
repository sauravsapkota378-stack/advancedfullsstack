<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthenticationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_seeder_creates_an_admin_with_a_hashed_password(): void
    {
        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check('Admin@123', $admin->password));
    }

    public function test_guest_can_view_login_and_registration_forms(): void
    {
        $this->get('/login')->assertOk()->assertSee('name="email"', false);
        $this->get('/register')->assertOk()->assertSee('name="password_confirmation"', false);
    }

    public function test_guest_can_register_and_cannot_choose_admin_role(): void
    {
        $this->post('/register', [
            'name' => 'New Staff',
            'email' => 'staff@example.com',
            'password' => 'secure-pass-123',
            'password_confirmation' => 'secure-pass-123',
            'role' => 'admin',
        ])->assertRedirect('/courses');

        $user = User::where('email', 'staff@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('user', $user->role);
        $this->assertTrue(Hash::check('secure-pass-123', $user->password));
    }

    public function test_registration_rejects_duplicate_email_and_mismatched_passwords(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/register', [
            'name' => 'New Staff',
            'email' => 'taken@example.com',
            'password' => 'secure-pass-123',
            'password_confirmation' => 'different-pass-123',
        ])->assertSessionHasErrors(['email', 'password']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_user_can_log_in_and_invalid_credentials_are_rejected_generically(): void
    {
        $user = User::factory()->create([
            'email' => 'staff@example.com',
            'password' => 'secure-pass-123',
        ]);
        $oldSessionId = session()->getId();

        $this->post('/login', [
            'email' => 'staff@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => 'staff@example.com',
            'password' => 'secure-pass-123',
        ])->assertRedirect('/courses');

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_logout_invalidates_authentication_and_protects_pages(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest();

        $this->get('/courses')->assertRedirect('/login');
        $this->get('/students')->assertRedirect('/login');
    }

    public function test_course_gate_denies_other_users_course_operations(): void
    {
        $owner = User::factory()->create();
        $course = $owner->courses()->create($this->courseData());
        $this->actingAs(User::factory()->create());

        $this->get("/courses/{$course->id}")->assertForbidden();
        $this->get("/courses/{$course->id}/edit")->assertForbidden();
        $this->put("/courses/{$course->id}", $this->courseData())->assertForbidden();
        $this->delete("/courses/{$course->id}")->assertForbidden();

        $this->assertDatabaseHas('courses', ['id' => $course->id]);
    }

    public function test_admin_can_view_and_manage_all_courses(): void
    {
        $owner = User::factory()->create();
        $course = $owner->courses()->create($this->courseData());
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/courses')->assertOk()->assertSee('Shared course');
        $this->get("/courses/{$course->id}")->assertOk();
        $this->put("/courses/{$course->id}", $this->courseData(['name' => 'Updated by admin']))
            ->assertRedirect("/courses/{$course->id}");

        $this->delete("/courses/{$course->id}")->assertRedirect('/courses');
        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
    }

    public function test_course_and_student_routes_require_authentication(): void
    {
        $this->get('/courses')->assertRedirect('/login');
        $this->get('/courses/create')->assertRedirect('/login');
        $this->get('/students')->assertRedirect('/login');
        $this->get('/students/create')->assertRedirect('/login');
    }

    public function test_api_routes_require_authentication_and_enforce_course_ownership(): void
    {
        $this->getJson('/api/courses')->assertUnauthorized();
        $this->getJson('/api/students')->assertUnauthorized();

        $owner = User::factory()->create();
        $course = $owner->courses()->create($this->courseData());
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/courses/{$course->id}")->assertForbidden();
    }

    private function courseData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Shared course',
            'description' => 'Course description.',
            'duration' => 6,
            'fee' => '100.00',
            'difficulty' => 'easy',
            'is_active' => true,
        ], $overrides);
    }
}
