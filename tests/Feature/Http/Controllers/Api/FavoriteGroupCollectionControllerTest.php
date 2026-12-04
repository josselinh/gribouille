<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\EmailNotification;
use App\Models\GroupCollection;
use App\Models\User;
use App\Notifications\ItemFavorited;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FavoriteGroupCollectionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_adds_public_item_of_another_user_to_favorites_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $item = GroupCollection::factory()->public()->create();

        $this->actingAs($user)->putJson("/api/group-collections/{$item->id}/favorite")->assertNoContent();
        $this->actingAs($user)->putJson("/api/group-collections/{$item->id}/favorite")->assertNoContent();

        $this->assertSame(1, $user->favoriteGroupCollections()->count());
    }

    public function test_update_notifies_the_creator_who_turned_on_collection_emails(): void
    {
        Notification::fake();
        $creator = User::factory()->create(['email_notifications' => [EmailNotification::GroupCollectionFavorited->value => true]]);
        $user = User::factory()->create();
        $item = GroupCollection::factory()->public()->createdBy($creator)->create();

        $this->actingAs($user)->putJson("/api/group-collections/{$item->id}/favorite")->assertNoContent();

        Notification::assertSentTo(
            $creator,
            ItemFavorited::class,
            fn (ItemFavorited $notification): bool => $notification->toMail($creator)->subject
                === "{$user->name} added your collection “{$item->name}” to their favorites",
        );
    }

    public function test_update_sends_no_email_to_a_creator_who_only_turned_off_collection_emails(): void
    {
        Notification::fake();
        $creator = User::factory()->create(['email_notifications' => [EmailNotification::GroupCollectionFavorited->value => false]]);
        $item = GroupCollection::factory()->public()->createdBy($creator)->create();

        $this->actingAs(User::factory()->create())->putJson("/api/group-collections/{$item->id}/favorite")->assertNoContent();

        Notification::assertSentTo($creator, ItemFavorited::class, fn (ItemFavorited $notification, array $channels): bool => $channels === ['database']);
    }

    public function test_update_returns_404_for_private_item_of_another_user(): void
    {
        $user = User::factory()->create();
        $item = GroupCollection::factory()->private()->create();

        $this->actingAs($user)->putJson("/api/group-collections/{$item->id}/favorite")->assertNotFound();

        $this->assertSame(0, $user->favoriteGroupCollections()->count());
    }

    public function test_destroy_removes_favorite_even_when_item_became_private(): void
    {
        $user = User::factory()->create();
        $item = GroupCollection::factory()->private()->create();
        $user->favoriteGroupCollections()->attach($item);

        $this->actingAs($user)->deleteJson("/api/group-collections/{$item->id}/favorite")->assertNoContent();

        $this->assertSame(0, $user->favoriteGroupCollections()->count());
    }

    public function test_show_flags_favorite(): void
    {
        $user = User::factory()->create();
        $item = GroupCollection::factory()->createdBy($user)->create();
        $user->favoriteGroupCollections()->attach($item);

        $this->actingAs($user)->getJson("/api/group-collections/{$item->id}")->assertJsonPath('data.is_favorite', true);
    }
}
