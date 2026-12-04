<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\EmailNotification;
use App\Enums\Locale;
use App\Models\User;
use App\Models\WordGroup;
use App\Notifications\ItemFavorited;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FavoriteWordGroupControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_adds_public_item_of_another_user_to_favorites_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $item = WordGroup::factory()->public()->create();

        $this->actingAs($user)->putJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();
        $this->actingAs($user)->putJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();

        $this->assertSame(1, $user->favoriteWordGroups()->count());
    }

    public function test_update_notifies_the_creator_once_even_when_favorited_again_after_removal(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $item = WordGroup::factory()->public()->createdBy(User::factory()->wantsEmails()->create())->create();

        $this->actingAs($user)->putJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();
        $this->actingAs($user)->putJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();
        $this->actingAs($user)->deleteJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();
        $this->actingAs($user)->putJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();

        Notification::assertSentToTimes($item->creator, ItemFavorited::class, 1);
        Notification::assertSentTo(
            $item->creator,
            ItemFavorited::class,
            fn (ItemFavorited $notification): bool => $notification->toMail($item->creator)->subject
                === "{$user->name} added your group “{$item->name}” to their favorites",
        );
    }

    public function test_the_email_links_to_the_group_on_the_version_of_the_site_of_its_language(): void
    {
        Notification::fake();
        $item = WordGroup::factory()->public()->inLanguage(Locale::Fr)->create();

        $this->actingAs(User::factory()->create())->putJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();

        Notification::assertSentTo(
            $item->creator,
            ItemFavorited::class,
            fn (ItemFavorited $notification): bool => $notification->toMail($item->creator)->actionUrl === url("/fr/groups/{$item->id}"),
        );
    }

    public function test_update_does_not_notify_when_favoriting_own_item(): void
    {
        Notification::fake();
        $user = User::factory()->wantsEmails()->create();
        $item = WordGroup::factory()->private()->createdBy($user)->create();

        $this->actingAs($user)->putJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_update_sends_no_email_to_a_creator_who_did_not_turn_them_on(): void
    {
        Notification::fake();
        $creator = User::factory()->create(['email_notifications' => [EmailNotification::GroupCollectionFavorited->value => true]]);
        $item = WordGroup::factory()->public()->createdBy($creator)->create();

        $this->actingAs(User::factory()->create())->putJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();

        Notification::assertSentTo($creator, ItemFavorited::class, fn (ItemFavorited $notification, array $channels): bool => $channels === ['database']);
    }

    public function test_update_returns_404_for_private_item_of_another_user(): void
    {
        $user = User::factory()->create();
        $item = WordGroup::factory()->private()->create();

        $this->actingAs($user)->putJson("/api/word-groups/{$item->id}/favorite")->assertNotFound();

        $this->assertSame(0, $user->favoriteWordGroups()->count());
    }

    public function test_destroy_removes_favorite_even_when_item_became_private(): void
    {
        $user = User::factory()->create();
        $item = WordGroup::factory()->private()->create();
        $user->favoriteWordGroups()->attach($item);

        $this->actingAs($user)->deleteJson("/api/word-groups/{$item->id}/favorite")->assertNoContent();

        $this->assertSame(0, $user->favoriteWordGroups()->count());
    }

    public function test_show_flags_favorite(): void
    {
        $user = User::factory()->create();
        $item = WordGroup::factory()->createdBy($user)->create();
        $user->favoriteWordGroups()->attach($item);

        $this->actingAs($user)->getJson("/api/word-groups/{$item->id}")->assertJsonPath('data.is_favorite', true);
    }
}
