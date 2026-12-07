<?php

namespace Tests\Feature;

use App\Actions\Workflows\ManageWorkflowState;
use App\Enums\WorkflowCommand;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_saving_a_request_creates_an_owned_workflow_and_reopens_its_history(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $text = "    Add keyboard shortcuts.\n      Keep the existing key bindings.";
        $this->actingAs($owner)->post(route('workflows.store'), [
            'request' => $text,
            'owner_id' => $other->id,
            'actor' => 'forged',
            'status' => 'planning',
        ])->assertRedirect();
        $id = DB::table('workflows')->value('id');

        $this->assertDatabaseHas('workflows', ['id' => $id, 'owner_id' => $owner->id, 'status' => 'inspecting']);
        $this->assertDatabaseHas('workflow_events', ['workflow_id' => $id, 'actor' => 'user:'.$owner->id, 'command' => 'create']);
        $this->assertDatabaseCount('runner_commands', 0);

        app(ManageWorkflowState::class)->apply($id, 1, WorkflowCommand::AmendRequest, 'user:'.$owner->id, 'Clarified scope', 'Add a save shortcut.');
        $this->get(route('workflows.show', $id))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('workflows/show')
            ->where('workflow.request_revision', 2)
            ->where('revisions.0.request', 'Add a save shortcut.')
            ->where('revisions.1.request', $text)
            ->where('events.0.cause', 'Clarified scope')
            ->where('events.1.sequence', 1));

        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard')
            ->has('workflows.data', 1)
            ->where('workflows.data.0.preview', 'Add a save shortcut.'));

        $this->actingAs($other)->get(route('workflows.show', $id))->assertNotFound();
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('workflows.data', 0));
    }

    public function test_private_workflow_history_is_encrypted_and_cleared_on_logout(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('workflows.store'), ['request' => 'Private request']);
        $id = DB::table('workflows')->value('id');
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')) ?? '',
        ];

        $this->get(route('workflows.show', $id), $headers)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('encryptHistory', true);
        $this->get(route('dashboard'), $headers)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('encryptHistory', true);
        $this->post(route('logout'), headers: ['X-Inertia' => 'true', 'X-Inertia-Version' => 'stale'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('home'));
        $this->get(route('home'))->assertViewHas('page', fn (array $page): bool => ($page['clearHistory'] ?? false) === true);
        $this->get(route('workflows.show', $id))->assertRedirect(route('login'));
    }

    public function test_guest_unverified_and_invalid_submissions_do_not_create_workflows(): void
    {
        $this->post(route('workflows.store'), ['request' => 'Guest request'])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('workflows.store'), ['request' => 'Unverified request'])
            ->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create())->from(route('dashboard'))
            ->post(route('workflows.store'), ['request' => '  '])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('request');
        $this->post(route('workflows.store'), ['request' => "\u{00a0}\u{2003}"])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('request');

        $this->assertDatabaseCount('workflows', 0);
    }
}
