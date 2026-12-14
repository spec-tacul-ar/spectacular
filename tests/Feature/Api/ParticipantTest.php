<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Invitation;
use App\Models\Project;
use App\Notifications\InvitationForExistingAccount;
use App\Notifications\InvitationForNewAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class ParticipantTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_feedback_endpoints_are_no_longer_available(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);

        $this->getJson('/api/comments?project_id=' . $fixture['project']->sqid)->assertNotFound();
        $this->postJson('/api/comments', [])->assertStatus(405);
        $this->postJson('/api/comments/anything/delete')->assertStatus(405);
        $this->postJson('/api/projects/' . $fixture['project']->sqid . '/readmark')->assertStatus(405);
    }

    public function test_participants_browse_endpoint_returns_project_members_with_account_names(): void
    {
        $project = Project::factory()->create();
        $otherProject = Project::factory()->create();

        $viewer = Account::factory()->create(['name' => 'Viewer Name']);
        $owner = Account::factory()->create(['name' => 'Owner Name']);
        $otherMember = Account::factory()->create(['name' => 'Other Member']);
        $outsider = Account::factory()->create();

        $viewerParticipant = $this->attachParticipant($viewer, $project, Role::VIEWER);
        $ownerParticipant = $this->attachParticipant($owner, $project, Role::OWNER);
        $this->attachParticipant($otherMember, $otherProject, Role::OWNER);

        $this->actingAsAccount($viewer);

        $this->getJson('/api/participants?project_id=' . $project->sqid)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'id' => $viewerParticipant->sqid,
                'account_name' => 'Viewer Name',
            ])
            ->assertJsonFragment([
                'id' => $ownerParticipant->sqid,
                'account_name' => 'Owner Name',
            ])
            ->assertJsonMissing(['account_name' => 'Other Member']);

        $this->actingAsAccount($outsider);

        $this->getJson('/api/participants?project_id=' . $project->sqid)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_id');
    }

    public function test_participants_browse_endpoint_requires_a_valid_project_id(): void
    {
        $this->actingAsAccount();

        $this->getJson('/api/participants')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_id');

        $this->getJson('/api/participants?project_id=not-an-id')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_id');
    }

    public function test_invitations_add_endpoint_allows_owners_and_rejects_non_owners(): void
    {
        Notification::fake();

        $project = Project::factory()->create();

        $owner = Account::factory()->create();
        $editor = Account::factory()->create();
        $viewer = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->attachParticipant($viewer, $project, Role::VIEWER);

        $this->actingAsAccount($owner);

        $this->postJson('/api/invitations', [
            'email' => 'new-person@example.test',
            'project_id' => $project->sqid,
            'role' => Role::VIEWER->value,
        ])->assertCreated();

        $invitation = Invitation::query()->where('email', 'new-person@example.test')->firstOrFail();

        $this->assertDatabaseHas('invitations', [
            'id' => $invitation->id,
            'project_id' => $project->id,
            'role' => Role::VIEWER->value,
        ]);
        Notification::assertSentOnDemand(InvitationForNewAccount::class);

        $this->actingAsAccount($editor);

        $this->postJson('/api/invitations', [
            'email' => 'blocked-editor@example.test',
            'project_id' => $project->sqid,
            'role' => Role::VIEWER->value,
        ])->assertUnprocessable()->assertJsonValidationErrors('project_id');

        $this->actingAsAccount($viewer);

        $this->postJson('/api/invitations', [
            'email' => 'blocked-viewer@example.test',
            'project_id' => $project->sqid,
            'role' => Role::VIEWER->value,
        ])->assertUnprocessable()->assertJsonValidationErrors('project_id');
    }

    public function test_invitations_add_endpoint_notifies_existing_accounts_directly(): void
    {
        Notification::fake();

        $project = Project::factory()->create();
        $owner = Account::factory()->create();
        $recipient = Account::factory()->create(['email' => 'existing@example.test']);

        $this->attachParticipant($owner, $project, Role::OWNER);

        $this->actingAsAccount($owner);

        $this->postJson('/api/invitations', [
            'email' => $recipient->email,
            'project_id' => $project->sqid,
            'role' => Role::EDITOR->value,
        ])->assertCreated();

        $invitation = Invitation::query()->where('email', $recipient->email)->firstOrFail();

        Notification::assertSentTo(
            $recipient,
            InvitationForExistingAccount::class,
            fn(InvitationForExistingAccount $notification) => $notification->invitation->is($invitation),
        );
    }

    public function test_archived_projects_reject_invitation_changes(): void
    {
        Notification::fake();

        $project = Project::factory()->archived()->create();
        $owner = Account::factory()->create();
        $invitee = Account::factory()->create(['email_verified_at' => now()]);

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->actingAsAccount($owner);

        $this->postJson('/api/invitations', [
            'email' => 'new-person@example.test',
            'project_id' => $project->sqid,
            'role' => Role::VIEWER->value,
        ])->assertUnprocessable()->assertJsonValidationErrors('project_id');

        $invitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create(['email' => $invitee->email]);

        $this->postJson('/api/invitations/' . $invitation->sqid . '/delete')->assertForbidden();
        $this->assertDatabaseHas('invitations', ['id' => $invitation->id]);

        $this->actingAsAccount($invitee);

        $this->postJson('/api/invitations/' . $invitation->sqid . '/accept')->assertForbidden();
        $this->assertDatabaseMissing('participants', [
            'account_id' => $invitee->id,
            'project_id' => $project->id,
        ]);
    }

    public function test_invitations_browse_endpoint_returns_project_and_incoming_invitations_without_leaking_other_projects(): void
    {
        $project = Project::factory()->create();
        $otherProject = Project::factory()->create();

        $owner = Account::factory()->create();
        $recipient = Account::factory()->create(['email' => 'invitee@example.test']);
        $outsider = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);

        $projectInvitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => $recipient->email,
                'role' => Role::VIEWER,
            ]);

        Invitation::factory()
            ->for($owner, 'account')
            ->for($otherProject)
            ->create([
                'email' => 'someone-else@example.test',
                'role' => Role::EDITOR,
            ]);

        $this->actingAsAccount($owner);

        $this->getJson('/api/invitations?project_id=' . $project->sqid)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $projectInvitation->sqid)
            ->assertJsonPath('data.0.account_name', $owner->name)
            ->assertJsonMissingPath('data.0.project_name');

        $this->actingAsAccount($recipient);

        $this->getJson('/api/invitations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $projectInvitation->sqid)
            ->assertJsonPath('data.0.project_name', $project->name)
            ->assertJsonPath('data.0.account_name', $owner->name);

        $this->actingAsAccount($outsider);

        $this->getJson('/api/invitations?project_id=' . $project->sqid)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_id');
    }

    public function test_invitations_accept_endpoint_is_limited_to_the_invited_account(): void
    {
        Notification::fake();

        $project = Project::factory()->create();
        $owner = Account::factory()->create();
        $recipient = Account::factory()->create(['email' => 'invitee@example.test']);
        $outsider = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);

        $invitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => $recipient->email,
                'role' => Role::VIEWER,
            ]);

        $this->actingAsAccount($outsider);
        $this->postJson('/api/invitations/' . $invitation->sqid . '/accept')->assertNotFound();

        $this->actingAsAccount($recipient);
        $this->postJson('/api/invitations/' . $invitation->sqid . '/accept')->assertNoContent();

        $this->assertDatabaseHas('participants', [
            'account_id' => $recipient->id,
            'project_id' => $project->id,
            'role' => Role::VIEWER->value,
        ]);
        $this->assertDatabaseMissing('invitations', ['id' => $invitation->id]);
    }

    public function test_invitations_accept_endpoint_requires_a_verified_email_address(): void
    {
        $project = Project::factory()->create();
        $owner = Account::factory()->create();
        $recipient = Account::factory()->unverified()->create(['email' => 'invitee@example.test']);

        $this->attachParticipant($owner, $project, Role::OWNER);

        $invitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => $recipient->email,
                'role' => Role::VIEWER,
            ]);

        $this->actingAsAccount($recipient);
        $this->postJson('/api/invitations/' . $invitation->sqid . '/accept')
            ->assertForbidden();

        $this->assertDatabaseMissing('participants', [
            'account_id' => $recipient->id,
            'project_id' => $project->id,
        ]);
        $this->assertDatabaseHas('invitations', ['id' => $invitation->id]);
    }

    public function test_signed_invitation_route_redirects_guests_to_the_app(): void
    {
        $project = Project::factory()->create();
        $owner = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);

        $invitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => 'invitee@example.test',
                'role' => Role::VIEWER,
            ]);

        $url = URL::signedRoute('invitations.accept', $invitation);

        $this->get($url)
            ->assertRedirect('/app/register');
    }

    public function test_signed_invitation_route_verifies_the_email_and_accepts_the_invitation(): void
    {
        Notification::fake();

        $project = Project::factory()->create();
        $owner = Account::factory()->create();
        $recipient = Account::factory()->unverified()->create(['email' => 'invitee@example.test']);

        $this->attachParticipant($owner, $project, Role::OWNER);

        $invitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => $recipient->email,
                'role' => Role::VIEWER,
            ]);

        $this->actingAs($recipient);

        $this->get(URL::signedRoute('invitations.accept', $invitation))
            ->assertRedirect($project->url);

        $this->assertTrue($recipient->fresh()->hasVerifiedEmail());
        $this->assertDatabaseHas('participants', [
            'account_id' => $recipient->id,
            'project_id' => $project->id,
            'role' => Role::VIEWER->value,
        ]);
        $this->assertDatabaseMissing('invitations', ['id' => $invitation->id]);
    }

    public function test_signed_invitation_route_is_forbidden_for_a_different_authenticated_account(): void
    {
        $project = Project::factory()->create();
        $owner = Account::factory()->create();
        $recipient = Account::factory()->create(['email' => 'invitee@example.test']);
        $outsider = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);

        $invitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => $recipient->email,
                'role' => Role::VIEWER,
            ]);

        $this->actingAs($outsider);

        $this->get(URL::signedRoute('invitations.accept', $invitation))
            ->assertNotFound();

        $this->assertDatabaseMissing('participants', [
            'account_id' => $outsider->id,
            'project_id' => $project->id,
        ]);
        $this->assertDatabaseHas('invitations', ['id' => $invitation->id]);
    }

    public function test_invitations_delete_endpoint_allows_project_owners_and_recipients_only(): void
    {
        $project = Project::factory()->create();
        $owner = Account::factory()->create();
        $recipient = Account::factory()->create(['email' => 'recipient@example.test']);
        $outsider = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);

        $recipientInvitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => $recipient->email,
            ]);

        $ownerInvitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => 'other@example.test',
            ]);

        $this->actingAsAccount($outsider);
        $this->postJson('/api/invitations/' . $recipientInvitation->sqid . '/delete')->assertNotFound();

        $this->actingAsAccount($recipient);
        $this->postJson('/api/invitations/' . $recipientInvitation->sqid . '/delete')->assertNoContent();
        $this->assertDatabaseMissing('invitations', ['id' => $recipientInvitation->id]);

        $this->actingAsAccount($owner);
        $this->postJson('/api/invitations/' . $ownerInvitation->sqid . '/delete')->assertNoContent();
        $this->assertDatabaseMissing('invitations', ['id' => $ownerInvitation->id]);
    }

    public function test_invitations_delete_endpoint_requires_a_verified_email_address_for_recipients(): void
    {
        $project = Project::factory()->create();
        $owner = Account::factory()->create();
        $recipient = Account::factory()->unverified()->create(['email' => 'recipient@example.test']);

        $this->attachParticipant($owner, $project, Role::OWNER);

        $invitation = Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create([
                'email' => $recipient->email,
            ]);

        $this->actingAsAccount($recipient);
        $this->postJson('/api/invitations/' . $invitation->sqid . '/delete')
            ->assertForbidden();

        $this->assertDatabaseHas('invitations', ['id' => $invitation->id]);
    }

    public function test_participants_edit_endpoint_requires_owner_permissions(): void
    {
        $project = Project::factory()->create();

        $owner = Account::factory()->create();
        $editor = Account::factory()->create();
        $viewer = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $viewerParticipant = $this->attachParticipant($viewer, $project, Role::VIEWER);

        $this->actingAsAccount($editor);
        $this->postJson('/api/participants/' . $viewerParticipant->sqid . '/edit', [
            'role' => Role::EDITOR->value,
        ])->assertForbidden();

        $this->actingAsAccount($owner);
        $this->postJson('/api/participants/' . $viewerParticipant->sqid . '/edit', [
            'role' => Role::EDITOR->value,
        ])->assertOk();

        $this->assertDatabaseHas('participants', [
            'id' => $viewerParticipant->id,
            'role' => Role::EDITOR->value,
        ]);
    }

    public function test_newer_owners_cannot_demote_older_owners(): void
    {
        $project = Project::factory()->create();

        $olderOwner = Account::factory()->create();
        $newerOwner = Account::factory()->create();

        $olderParticipant = $this->attachParticipant($olderOwner, $project, Role::OWNER);
        $newerParticipant = $this->attachParticipant($newerOwner, $project, Role::OWNER);

        $olderParticipant->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();
        $newerParticipant->forceFill(['updated_at' => now()])->saveQuietly();

        $this->actingAsAccount($newerOwner);

        $this->postJson('/api/participants/' . $olderParticipant->sqid . '/edit', [
            'role' => Role::EDITOR->value,
        ])->assertForbidden();

        $this->assertDatabaseHas('participants', [
            'id' => $olderParticipant->id,
            'role' => Role::OWNER->value,
        ]);
    }

    public function test_older_owners_can_demote_newer_owners(): void
    {
        $project = Project::factory()->create();

        $olderOwner = Account::factory()->create();
        $newerOwner = Account::factory()->create();

        $olderParticipant = $this->attachParticipant($olderOwner, $project, Role::OWNER);
        $newerParticipant = $this->attachParticipant($newerOwner, $project, Role::OWNER);

        $olderParticipant->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();
        $newerParticipant->forceFill(['updated_at' => now()])->saveQuietly();

        $this->actingAsAccount($olderOwner);

        $this->postJson('/api/participants/' . $newerParticipant->sqid . '/edit', [
            'role' => Role::EDITOR->value,
        ])->assertOk();

        $this->assertDatabaseHas('participants', [
            'id' => $newerParticipant->id,
            'role' => Role::EDITOR->value,
        ]);
    }

    public function test_owners_cannot_demote_other_owners_with_the_same_timestamp(): void
    {
        $project = Project::factory()->create();

        $owner = Account::factory()->create();
        $peer = Account::factory()->create();
        $timestamp = now()->subMinute();

        $ownerParticipant = $this->attachParticipant($owner, $project, Role::OWNER);
        $peerParticipant = $this->attachParticipant($peer, $project, Role::OWNER);

        $ownerParticipant->forceFill(['updated_at' => $timestamp])->saveQuietly();
        $peerParticipant->forceFill(['updated_at' => $timestamp])->saveQuietly();

        $this->actingAsAccount($owner);

        $this->postJson('/api/participants/' . $peerParticipant->sqid . '/edit', [
            'role' => Role::EDITOR->value,
        ])->assertForbidden();
    }

    public function test_participants_delete_endpoint_cannot_remove_the_last_owner_and_allows_other_removals(): void
    {
        $soleOwnerProject = Project::factory()->create();
        $soleOwner = Account::factory()->create();
        $soleOwnerParticipant = $this->attachParticipant($soleOwner, $soleOwnerProject, Role::OWNER);

        $this->actingAsAccount($soleOwner);
        $this->postJson('/api/participants/' . $soleOwnerParticipant->sqid . '/delete')->assertForbidden();

        $project = Project::factory()->create();
        $owner = Account::factory()->create();
        $viewer = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $viewerParticipant = $this->attachParticipant($viewer, $project, Role::VIEWER);

        $this->actingAsAccount($owner);
        $this->postJson('/api/participants/' . $viewerParticipant->sqid . '/delete')->assertNoContent();

        $this->assertDatabaseMissing('participants', ['id' => $viewerParticipant->id]);
    }

    public function test_newer_owners_cannot_delete_older_owners_but_older_owners_can_delete_newer_owners(): void
    {
        $project = Project::factory()->create();

        $olderOwner = Account::factory()->create();
        $newerOwner = Account::factory()->create();

        $olderParticipant = $this->attachParticipant($olderOwner, $project, Role::OWNER);
        $newerParticipant = $this->attachParticipant($newerOwner, $project, Role::OWNER);

        $olderParticipant->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();
        $newerParticipant->forceFill(['updated_at' => now()])->saveQuietly();

        $this->actingAsAccount($newerOwner);

        $this->postJson('/api/participants/' . $olderParticipant->sqid . '/delete')->assertForbidden();

        $this->actingAsAccount($olderOwner);

        $this->postJson('/api/participants/' . $newerParticipant->sqid . '/delete')->assertNoContent();

        $this->assertDatabaseHas('participants', ['id' => $olderParticipant->id]);
        $this->assertDatabaseMissing('participants', ['id' => $newerParticipant->id]);
    }

    public function test_non_owner_participants_can_remove_themselves_but_not_other_participants(): void
    {
        $project = Project::factory()->create();

        $owner = Account::factory()->create();
        $viewer = Account::factory()->create();
        $otherViewer = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $viewerParticipant = $this->attachParticipant($viewer, $project, Role::VIEWER);
        $otherViewerParticipant = $this->attachParticipant($otherViewer, $project, Role::VIEWER);

        $this->actingAsAccount($viewer);

        $this->postJson('/api/participants/' . $otherViewerParticipant->sqid . '/delete')->assertForbidden();

        $this->postJson('/api/participants/' . $viewerParticipant->sqid . '/delete')->assertNoContent();

        $this->assertDatabaseMissing('participants', ['id' => $viewerParticipant->id]);
        $this->assertDatabaseHas('participants', ['id' => $otherViewerParticipant->id]);
    }

    public function test_participants_can_leave_archived_projects_without_managing_other_participants(): void
    {
        $project = Project::factory()->archived()->create();

        $owner = Account::factory()->create();
        $otherOwner = Account::factory()->create();
        $viewer = Account::factory()->create();

        $ownerParticipant = $this->attachParticipant($owner, $project, Role::OWNER);
        $otherOwnerParticipant = $this->attachParticipant($otherOwner, $project, Role::OWNER);
        $viewerParticipant = $this->attachParticipant($viewer, $project, Role::VIEWER);

        $this->actingAsAccount($owner);

        $this->postJson('/api/participants/' . $viewerParticipant->sqid . '/delete')->assertForbidden();
        $this->postJson('/api/participants/' . $ownerParticipant->sqid . '/delete')->assertNoContent();

        $this->assertDatabaseMissing('participants', ['id' => $ownerParticipant->id]);
        $this->assertDatabaseHas('participants', ['id' => $viewerParticipant->id]);

        $this->actingAsAccount($otherOwner);

        $this->postJson('/api/participants/' . $otherOwnerParticipant->sqid . '/delete')->assertForbidden();
        $this->assertDatabaseHas('participants', ['id' => $otherOwnerParticipant->id]);

        $this->actingAsAccount($viewer);

        $this->postJson('/api/participants/' . $viewerParticipant->sqid . '/delete')->assertNoContent();
        $this->assertDatabaseMissing('participants', ['id' => $viewerParticipant->id]);
    }
}
