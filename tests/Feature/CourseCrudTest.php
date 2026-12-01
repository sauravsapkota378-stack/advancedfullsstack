<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
    }

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Laravel Fundamentals',
            'description' => 'Routing, Blade and Eloquent.',
            'duration' => 8,
            'fee' => '15000.50',
            'difficulty' => 'medium',
            'is_active' => '1',
        ], $overrides);
    }

    private function createCourse(array $overrides = []): Course
    {
        return $this->owner->courses()->create($this->validData($overrides));
    }

    public function test_list_page_shows_empty_state(): void
    {
        $this->get('/courses')
            ->assertOk()
            ->assertSee('No courses found');
    }

    public function test_create_form_renders(): void
    {
        $this->get('/courses/create')
            ->assertOk()
            ->assertSee('Create Course')
            ->assertSee('name="name"', false)
            ->assertSee('name="duration"', false)
            ->assertSee('name="fee"', false)
            ->assertSee('name="difficulty"', false)
            ->assertSee('name="is_active"', false);
    }

    public function test_course_can_be_created(): void
    {
        $this->post('/courses', $this->validData())
            ->assertRedirect('/courses')
            ->assertSessionHas('success');

        $course = Course::first();
        $this->assertSame('Laravel Fundamentals', $course->name);
        $this->assertSame(8, $course->duration);
        $this->assertSame('15000.50', $course->fee);
        $this->assertTrue($course->is_active);
        $this->assertSame($this->owner->id, $course->user_id);

        $this->get('/courses')
            ->assertSee('Laravel Fundamentals')
            ->assertSee('15,000.50');
    }

    public function test_unchecked_active_box_saves_inactive_course(): void
    {
        $this->post('/courses', $this->validData(['is_active' => '0']));

        $this->assertFalse(Course::first()->is_active);
    }

    public function test_create_validates_input(): void
    {
        $this->post('/courses', [
            'duration' => 0,
            'fee' => -5,
            'difficulty' => 'impossible',
        ])->assertSessionHasErrors(['name', 'duration', 'fee', 'difficulty']);

        $this->assertDatabaseCount('courses', 0);
    }

    public function test_course_detail_and_edit_pages_render(): void
    {
        $course = $this->createCourse();

        $this->get("/courses/{$course->id}")
            ->assertOk()
            ->assertSee('Routing, Blade and Eloquent.');

        $this->get("/courses/{$course->id}/edit")
            ->assertOk()
            ->assertSee('value="medium" selected', false);
    }

    public function test_missing_course_returns_404(): void
    {
        $this->get('/courses/999')->assertNotFound();
    }

    public function test_course_can_be_updated(): void
    {
        $course = $this->createCourse();

        $this->put("/courses/{$course->id}", $this->validData([
            'difficulty' => 'hard',
            'is_active' => '0',
        ]))
            ->assertRedirect("/courses/{$course->id}")
            ->assertSessionHas('success');

        $course->refresh();
        $this->assertSame('hard', $course->difficulty);
        $this->assertFalse($course->is_active);
    }

    public function test_course_can_be_deleted(): void
    {
        $course = $this->createCourse();

        $this->delete("/courses/{$course->id}")
            ->assertRedirect('/courses')
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
    }

    public function test_course_owner_cannot_be_overridden_by_request(): void
    {
        $anotherUser = User::factory()->create();

        $this->post('/courses', $this->validData(['user_id' => $anotherUser->id]))
            ->assertRedirect('/courses');

        $this->assertDatabaseHas('courses', [
            'name' => 'Laravel Fundamentals',
            'user_id' => $this->owner->id,
        ]);
    }

    public function test_regular_user_sees_only_their_own_courses(): void
    {
        $this->createCourse();
        $otherUser = User::factory()->create();
        $otherUser->courses()->create($this->validData(['name' => 'Private course']));

        $this->get('/courses')
            ->assertOk()
            ->assertSee('Laravel Fundamentals')
            ->assertDontSee('Private course');
    }
}
