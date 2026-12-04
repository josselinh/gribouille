<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\ShareType;
use App\Listeners\PruneAppNotifications;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use App\Models\WordGroupAccessRequest;
use App\Notifications\AccessRequested;
use App\Notifications\ItemFavorited;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_401_for_guest(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
        $this->postJson('/api/notifications/read-all')->assertUnauthorized();
    }

    public function test_lists_the_notifications_most_recent_first_with_current_names_and_the_unread_count(): void
    {
        $creator = User::factory()->create();
        $fan = User::factory()->create(['name' => 'Alice']);
        $wordGroup = WordGroup::factory()->public()->createdBy($creator)->create(['name' => 'Animals']);
        $this->travel(-1)->days();
        $wordGroup->addToFavoritesOf($fan);
        $this->travelBack();
        $accessRequest = WordGroup::factory()->openToMembersOnly()->createdBy($creator)->create(['name' => 'Jobs'])->requestAccess($fan);
        $wordGroup->update(['name' => 'Farm animals']);
        $fan->update(['name' => 'Alice B.']);

        $this->actingAs($creator)->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 2)
            ->assertJsonPath('data.0.type', 'access_requested')
            ->assertJsonPath('data.0.purpose', 'contribution')
            ->assertJsonPath('data.0.item', ['kind' => 'word-groups', 'id' => $accessRequest->word_group_id, 'name' => 'Jobs', 'language' => 'en'])
            ->assertJsonPath('data.1.type', 'item_favorited')
            ->assertJsonPath('data.1.actor', ['id' => $fan->id, 'name' => 'Alice B.'])
            ->assertJsonPath('data.1.item.name', 'Farm animals')
            ->assertJsonPath('data.1.read_at', null);
        $this->actingAs($creator)->getJson('/api/notifications/unread-count')->assertExactJson(['data' => ['unread_count' => 2]]);
    }

    public function test_deciding_a_request_marks_its_notification_as_read(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->openToContributions()->createdBy($creator)->create();
        $accessRequest = $wordGroup->requestAccess(User::factory()->create());

        $this->actingAs($creator)->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread_count', 1);
        $this->actingAs($creator)->postJson("/api/access-requests/word-groups/{$accessRequest->id}/refuse")->assertNoContent();

        $this->actingAs($creator)->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread_count', 0);
        $this->assertNotNull($creator->notifications()->sole()->read_at);
    }

    public function test_a_request_already_decided_when_its_notification_is_sent_is_not_shown(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->openToContributions()->createdBy($creator)->create();
        $accessRequest = WordGroupAccessRequest::factory()->for($wordGroup, 'item')->refused()->create();

        $creator->notify(new AccessRequested($accessRequest));

        $this->assertSame(0, $creator->notifications()->count());
    }

    public function test_tells_the_requester_the_decision_and_the_type_of_sharing_later_changed(): void
    {
        $requester = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->openToContributions()->create();
        $accessRequest = $wordGroup->requestAccess($requester);
        $wordGroup->acceptAccessRequest($accessRequest);
        $this->travel(1)->minutes();
        $wordGroup->changeShareType($requester, ShareType::Full);

        $this->actingAs($requester)->getJson('/api/notifications')
            ->assertJsonPath('data.0.type', 'share_type_changed')
            ->assertJsonPath('data.0.share_type', 'full')
            ->assertJsonPath('data.0.actor.id', $wordGroup->created_by)
            ->assertJsonPath('data.1.type', 'access_request_decided')
            ->assertJsonPath('data.1.accepted', true)
            ->assertJsonPath('data.1.item.id', $wordGroup->id);
    }

    public function test_never_names_the_group_of_a_refused_request_sent_from_a_collection(): void
    {
        $requester = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->openToContributions()->create(['name' => 'Secret']);
        $accessRequest = $wordGroup->requestAccess($requester, ['via_group_collection_id' => GroupCollection::factory()->public()->create()->id]);
        $wordGroup->refuseAccessRequest($accessRequest);

        $this->actingAs($requester)->getJson('/api/notifications')
            ->assertJsonPath('data.0.accepted', false)
            ->assertJsonPath('data.0.item', null)
            ->assertDontSee('Secret')
            ->assertDontSee($wordGroup->id);
    }

    public function test_deletes_the_notifications_of_an_item_deleted_since(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->createdBy($creator)->create();
        $wordGroup->addToFavoritesOf(User::factory()->create());
        $wordGroup->delete();

        $this->actingAs($creator)->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread_count', 0);
        $this->assertSame(0, $creator->notifications()->count());
    }

    public function test_marks_a_notification_as_read_for_its_recipient_only(): void
    {
        $creator = User::factory()->create();
        WordGroup::factory()->public()->createdBy($creator)->create()->addToFavoritesOf(User::factory()->create());
        $notification = $creator->notifications()->sole();

        $this->actingAs(User::factory()->create())->postJson("/api/notifications/{$notification->id}/read")->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);

        $this->actingAs($creator)->postJson("/api/notifications/{$notification->id}/read")->assertNoContent();
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_marks_all_the_notifications_as_read_for_their_recipient_only(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->createdBy($creator)->create();
        $wordGroup->addToFavoritesOf(User::factory()->create());
        $wordGroup->addToFavoritesOf(User::factory()->create());
        $other = User::factory()->create();
        WordGroup::factory()->public()->createdBy($other)->create()->addToFavoritesOf(User::factory()->create());

        $this->actingAs($creator)->postJson('/api/notifications/read-all')->assertNoContent();

        $this->assertSame(0, $creator->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_keeps_only_the_latest_notifications_of_each_user(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->createdBy($creator)->create();
        $oldest = User::factory()->create();
        $creator->notify(new ItemFavorited($wordGroup, $oldest));

        foreach (range(1, PruneAppNotifications::KEPT) as $minutes) {
            $this->travel($minutes)->minutes();
            $creator->notify(new ItemFavorited($wordGroup, User::factory()->create()));
        }

        $this->assertSame(PruneAppNotifications::KEPT, $creator->notifications()->count());
        $this->assertFalse($creator->notifications()->where('data->actor_id', $oldest->id)->exists());
    }

    public function test_deleting_the_account_deletes_its_notifications(): void
    {
        $creator = User::factory()->create();
        WordGroup::factory()->public()->createdBy($creator)->create()->addToFavoritesOf(User::factory()->create());

        $this->actingAs($creator)->deleteJson('/api/user', ['password' => 'password'])->assertNoContent();

        $this->assertDatabaseCount('notifications', 0);
    }
}
