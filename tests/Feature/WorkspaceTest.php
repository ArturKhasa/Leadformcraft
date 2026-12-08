<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Form;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: User, 2: Workspace}
     */
    private function adminAndMember(): array
    {
        $admin = User::factory()->create();
        $member = User::factory()->member($admin->workspace)->create();

        return [$admin, $member, $admin->workspace];
    }

    public function test_registered_user_must_name_a_workspace_and_becomes_its_admin(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Артур', 'email' => 'owner@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('user.workspace', null);

        // Пока пространства нет, рабочие разделы закрыты.
        $this->getJson('/api/forms')->assertConflict()->assertJsonPath('code', 'workspace_required');
        $this->postJson('/api/forms')->assertConflict();
        $this->getJson('/api/max-bots')->assertConflict();

        $this->postJson('/api/workspace', ['name' => '  ООО Ромашка '])
            ->assertCreated()
            ->assertJsonPath('data.workspace.name', 'ООО Ромашка')
            ->assertJsonPath('data.role', 'admin');

        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.workspace.name', 'ООО Ромашка')->assertJsonPath('user.role', 'admin');
        $this->getJson('/api/forms')->assertOk();
        $this->postJson('/api/forms')->assertCreated();

        $this->assertSame(Workspace::sole()->id, Form::sole()->workspace_id);
    }

    public function test_workspace_name_is_required(): void
    {
        $user = User::factory()->withoutWorkspace()->create();

        $this->actingAs($user)->postJson('/api/workspace', ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->assertDatabaseEmpty('workspaces');
    }

    public function test_user_creates_another_workspace_and_switches_between_them(): void
    {
        $user = User::factory()->create();
        $first = $user->workspace;
        $form = Form::factory()->for($user)->create();

        $second = $this->actingAs($user)->postJson('/api/workspace', ['name' => 'Второе'])
            ->assertCreated()
            ->assertJsonPath('data.workspace.name', 'Второе')
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.workspaces', [
                ['id' => $first->id, 'name' => $first->name, 'role' => 'admin'],
                ['id' => Workspace::where('name', 'Второе')->sole()->id, 'name' => 'Второе', 'role' => 'admin'],
            ])
            ->json('data.workspace.id');

        $this->assertSame($user->id, Workspace::findOrFail($second)->owner_id);

        // В новом пространстве формы первого не видны даже автору.
        $this->getJson('/api/forms')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('totals.active', 0);
        $this->getJson("/api/forms/{$form->id}")->assertForbidden();
        $this->getJson('/api/workspace/users')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/api/workspaces/{$first->id}/switch")->assertOk()->assertJsonPath('data.workspace.id', $first->id);
        $this->getJson('/api/forms')->assertOk()->assertJsonPath('data.0.id', $form->id);
    }

    public function test_user_cannot_switch_to_a_workspace_they_are_not_in(): void
    {
        $user = User::factory()->create();
        $foreign = User::factory()->create()->workspace;

        $this->actingAs($user)->postJson("/api/workspaces/{$foreign->id}/switch")->assertNotFound();

        $this->assertNotSame($foreign->id, $user->refresh()->workspace_id);
    }

    public function test_page_opened_before_switching_workspace_cannot_write_to_the_new_one(): void
    {
        $user = User::factory()->create();
        $first = $user->workspace_id;
        $this->actingAs($user)->postJson('/api/workspace', ['name' => 'Второе'])->assertCreated();

        $this->postJson('/api/forms', [], ['X-Workspace' => $first])->assertConflict()->assertJsonPath('code', 'workspace_changed');

        $this->assertDatabaseEmpty('forms');
    }

    public function test_number_of_owned_workspaces_is_limited(): void
    {
        $user = User::factory()->create();
        Workspace::factory()->count(Workspace::MAX_OWNED - 1)->create(['owner_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/workspace', ['name' => 'Лишнее'])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->assertDatabaseMissing('workspaces', ['name' => 'Лишнее']);
    }

    public function test_member_who_created_own_workspace_keeps_member_role_in_the_team_list(): void
    {
        [$admin, $member] = $this->adminAndMember();
        Form::factory()->for($member)->create();
        $this->actingAs($member)->postJson('/api/workspace', ['name' => 'Своё'])->assertCreated()->assertJsonPath('data.role', 'admin');
        $this->postJson('/api/forms')->assertCreated();

        // Админ первого пространства видит его участником и не видит формы и названия других его пространств.
        $list = $this->actingAs($admin)->getJson('/api/workspace/users')->assertOk();
        $list->assertJsonPath('data.1.id', $member->id)->assertJsonPath('data.1.role', 'member')->assertJsonPath('data.1.formsCount', 1);
        $list->assertJsonMissingPath('data.1.workspaces');
        $this->assertStringNotContainsString('Своё', $list->getContent());
    }

    public function test_admin_cannot_reset_password_of_a_member_with_other_workspaces_or_demote_the_owner(): void
    {
        [$admin, $member, $workspace] = $this->adminAndMember();
        $second = User::factory()->adminOf($workspace)->create();
        $this->actingAs($member)->postJson('/api/workspace', ['name' => 'Своё'])->assertCreated();
        $oldHash = $member->refresh()->password;

        $this->actingAs($admin)->postJson("/api/workspace/users/{$member->id}/password")->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->assertSame($oldHash, $member->refresh()->password);

        $this->actingAs($second)->patchJson("/api/workspace/users/{$admin->id}", ['role' => 'member'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertTrue($admin->refresh()->isAdmin());
    }

    public function test_only_admin_renames_workspace(): void
    {
        [$admin, $member, $workspace] = $this->adminAndMember();

        $this->actingAs($member)->patchJson('/api/workspace', ['name' => 'Взлом'])->assertForbidden();
        $this->actingAs($admin)->patchJson('/api/workspace', ['name' => 'Новое имя'])->assertOk()->assertJsonPath('data.workspace.name', 'Новое имя');

        $this->assertSame('Новое имя', $workspace->refresh()->name);
    }

    public function test_admin_creates_member_by_email_and_generated_password_is_shown_once(): void
    {
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/workspace/users', ['email' => 'manager@example.com', 'role' => 'member']);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'manager@example.com')
            ->assertJsonPath('data.name', 'manager')
            ->assertJsonPath('data.role', 'member')
            ->assertJsonPath('data.workspace.id', $admin->workspace_id);

        $password = $response->json('password');
        $this->assertSame(12, strlen($password));

        $created = User::where('email', 'manager@example.com')->sole();
        $this->assertSame($admin->workspace_id, $created->workspace_id);
        $this->assertTrue(Hash::check($password, $created->password));

        // В списке участников пароля уже нет.
        $list = $this->getJson('/api/workspace/users')->assertOk()->assertJsonCount(2, 'data');
        $this->assertStringNotContainsString($password, $list->getContent());
        $list->assertJsonMissingPath('data.1.password');

        // Созданный участник входит своим паролем и сразу попадает в пространство.
        auth()->logout();
        $this->postJson('/api/login', ['email' => 'manager@example.com', 'password' => $password])
            ->assertOk()
            ->assertJsonPath('user.workspace.id', $admin->workspace_id)
            ->assertJsonPath('user.role', 'member');
    }

    public function test_admin_can_create_another_admin_but_not_with_taken_email_or_unknown_role(): void
    {
        [$admin, $member] = $this->adminAndMember();
        $this->actingAs($admin);

        $this->postJson('/api/workspace/users', ['email' => 'boss@example.com', 'role' => 'admin'])->assertCreated()->assertJsonPath('data.role', 'admin');
        $this->postJson('/api/workspace/users', ['email' => $member->email, 'role' => 'member'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/workspace/users', ['email' => 'x@example.com', 'role' => 'owner'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson('/api/workspace/users', ['email' => 'not-an-email', 'role' => 'member'])->assertUnprocessable();

        $this->assertSame(3, $admin->workspace->users()->count());
    }

    public function test_member_cannot_manage_users(): void
    {
        [$admin, $member] = $this->adminAndMember();
        $this->actingAs($member);

        $this->getJson('/api/workspace/users')->assertForbidden();
        $this->postJson('/api/workspace/users', ['email' => 'friend@example.com', 'role' => 'admin'])->assertForbidden();
        $this->patchJson("/api/workspace/users/{$member->id}", ['role' => 'admin'])->assertForbidden();
        $this->patchJson("/api/workspace/users/{$admin->id}", ['role' => 'member'])->assertForbidden();
        $this->postJson("/api/workspace/users/{$admin->id}/password")->assertForbidden();

        $this->assertSame(WorkspaceRole::Member, $member->refresh()->role);
        $this->assertDatabaseMissing('users', ['email' => 'friend@example.com']);
    }

    public function test_admin_changes_role_of_a_member_but_not_own_role(): void
    {
        [$admin, $member] = $this->adminAndMember();
        $this->actingAs($admin);

        $this->patchJson("/api/workspace/users/{$member->id}", ['role' => 'admin'])->assertOk()->assertJsonPath('data.role', 'admin');
        $this->assertTrue($member->refresh()->isAdmin());

        $this->patchJson("/api/workspace/users/{$member->id}", ['role' => 'member'])->assertOk()->assertJsonPath('data.role', 'member');
        $this->patchJson("/api/workspace/users/{$admin->id}", ['role' => 'member'])->assertUnprocessable();

        $this->assertTrue($admin->refresh()->isAdmin());
    }

    public function test_admin_cannot_touch_users_of_another_workspace(): void
    {
        [$admin] = $this->adminAndMember();
        $stranger = User::factory()->member()->create();
        $this->actingAs($admin);

        $this->patchJson("/api/workspace/users/{$stranger->id}", ['role' => 'admin'])->assertNotFound();
        $this->postJson("/api/workspace/users/{$stranger->id}/password")->assertNotFound();

        $this->assertSame(WorkspaceRole::Member, $stranger->refresh()->role);
    }

    public function test_admin_resets_password_of_a_member(): void
    {
        [$admin, $member] = $this->adminAndMember();
        $oldHash = $member->password;

        $password = $this->actingAs($admin)->postJson("/api/workspace/users/{$member->id}/password")->assertOk()->json('password');

        $member->refresh();
        $this->assertNotSame($oldHash, $member->password);
        $this->assertTrue(Hash::check($password, $member->password));
        $this->postJson("/api/workspace/users/{$admin->id}/password")->assertUnprocessable();
    }

    public function test_member_sees_only_own_forms_and_admin_sees_the_whole_workspace(): void
    {
        [$admin, $member] = $this->adminAndMember();
        $adminForm = Form::factory()->for($admin)->create(['name' => 'Форма админа']);
        $memberForm = Form::factory()->for($member)->create(['name' => 'Форма участника']);
        Form::factory()->create(['name' => 'Чужое пространство']);

        $this->actingAs($member)->getJson('/api/forms?sort=name')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $memberForm->id)
            ->assertJsonPath('data.0.isOwn', true)
            ->assertJsonPath('totals.active', 1);
        $this->getJson("/api/forms/{$adminForm->id}")->assertForbidden();

        $this->actingAs($admin)->getJson('/api/forms?sort=name')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('totals.active', 2)
            ->assertJsonPath('data.1.id', $memberForm->id)
            ->assertJsonPath('data.1.isOwn', false)
            ->assertJsonPath('data.1.owner.email', $member->email);

        $this->getJson('/api/forms?owner=mine')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $adminForm->id);
    }

    public function test_admin_fully_manages_forms_of_members_but_admin_of_another_workspace_does_not(): void
    {
        [$admin, $member] = $this->adminAndMember();
        $form = Form::factory()->for($member)->create();

        $this->actingAs(User::factory()->create());
        $this->getJson("/api/forms/{$form->id}")->assertForbidden();
        $this->patchJson("/api/forms/{$form->id}", ['title' => 'Взлом'])->assertForbidden();
        $this->deleteJson("/api/forms/{$form->id}")->assertForbidden();

        $this->actingAs($admin);
        $this->getJson("/api/forms/{$form->id}")->assertOk();
        $this->getJson("/api/forms/{$form->id}/leads")->assertOk();
        $this->getJson("/api/forms/{$form->id}/analytics")->assertOk();
        $this->patchJson("/api/forms/{$form->id}", ['title' => 'Поправил админ'])->assertOk();
        $this->assertSame('Поправил админ', $form->refresh()->title);
        $this->assertSame($member->id, $form->user_id, 'автор формы не меняется');

        $this->deleteJson("/api/forms/{$form->id}")->assertNoContent();
        $this->assertModelMissing($form);
    }

    public function test_demoted_admin_loses_access_to_forms_of_others(): void
    {
        [$admin, $member] = $this->adminAndMember();
        $second = User::factory()->adminOf($admin->workspace)->create();
        $form = Form::factory()->for($member)->create();

        $this->actingAs($second)->getJson("/api/forms/{$form->id}")->assertOk();
        $this->actingAs($admin)->patchJson("/api/workspace/users/{$second->id}", ['role' => 'member'])->assertOk();
        $this->actingAs($second->refresh())->getJson("/api/forms/{$form->id}")->assertForbidden();
    }
}
