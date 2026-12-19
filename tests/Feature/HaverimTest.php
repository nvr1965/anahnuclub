<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use App\Translation\Translator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Tests\TestCase;

/** The Haverim mode: groups and private chats in one list, the open one beside it. */
class HaverimTest extends TestCase
{
    use RefreshDatabase;

    private function group(User $owner, string $slug, bool $private = false): Group
    {
        $group = Group::create(['owner_id' => $owner->id, 'name' => 'Хайфа '.$slug, 'slug' => $slug, 'published' => true, 'is_private' => $private]);
        $group->members()->attach($owner->id, ['role' => 'owner', 'approved' => true]);

        return $group;
    }

    public function test_everyone_keeps_the_classic_site_until_they_pick_haverim()
    {
        $anna = User::factory()->create();
        $dana = User::factory()->create();
        DB::table('friendships')->insert(['user_id' => $anna->id, 'friend_id' => $dana->id, 'accepted' => true]);
        $conversation = Conversation::between($anna, $dana);

        $this->actingAs($anna)->get('/feed')->assertInertia(fn ($page) => $page->where('ui_mode', 'classic'));
        $this->get('/messages')->assertOk()->assertInertia(fn ($page) => $page->component('messages/index'));
        $this->get("/messages/{$conversation->id}")->assertOk()->assertInertia(fn ($page) => $page->component('messages/index'));

        $anna->forceFill(['ui_skin' => 'stream'])->save();
        // Choosing Haverim opens it at once, and it is remembered: the feed (where signing in lands) leads there.
        $this->post('/ui-mode', ['mode' => 'haverim'])->assertRedirect('/haverim');
        $this->assertSame('haverim', $anna->fresh()->ui_mode);
        $this->actingAs($anna->fresh())->get('/feed')->assertRedirect('/haverim');
        // One look of its own, whatever style was picked for the social network.
        $this->get('/haverim')->assertInertia(fn ($page) => $page->where('ui_mode', 'haverim')->where('skin', 'club')->missing('friends'));
        // The pen asks for the friends to write to.
        $this->get('/haverim', ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'haverim/index', 'X-Inertia-Partial-Data' => 'friends', 'X-Inertia-Version' => Inertia::getVersion()])
            ->assertJsonPath('props.friends.0.id', $dana->id);
        // Links to the messenger (notifications, "Message" on a profile) land in the Haverim list.
        $this->get('/messages')->assertRedirect('/haverim');
        $this->get("/messages/{$conversation->id}")->assertRedirect("/haverim/chats/{$conversation->id}");

        $this->post('/ui-mode', ['mode' => 'telegram'])->assertSessionHasErrors('mode');
        // "Back to the social network" in the menu: the feed and the chosen style again.
        $this->post('/ui-mode', ['mode' => 'classic'])->assertRedirect('/feed');
        $this->actingAs($anna->fresh())->get('/messages')->assertOk();
        $this->get('/feed')->assertOk()->assertInertia(fn ($page) => $page->where('skin', 'stream'));
        // Guests always see the classic site, and the Haverim pages are for members.
        auth()->logout();
        $this->get('/')->assertInertia(fn ($page) => $page->where('ui_mode', 'classic'));
        $this->get('/haverim')->assertRedirect('/login');
    }

    public function test_groups_and_chats_share_one_list_newest_first_with_unread_counts()
    {
        $this->app->instance(Translator::class, new FakeTranslator);
        $anna = User::factory()->create(['locale' => 'ru']);
        $dana = User::factory()->create(['locale' => 'he']);
        DB::table('friendships')->insert(['user_id' => $anna->id, 'friend_id' => $dana->id, 'accepted' => true]);
        $haifa = $this->group($dana, 'haifa');
        $haifa->members()->attach($anna->id, ['approved' => true]);
        DB::table('group_user')->where('user_id', $anna->id)->update(['created_at' => now()->subDays(2), 'last_read_at' => now()->subDay()]);
        $quiet = $this->group($dana, 'quiet');
        $quiet->members()->attach($anna->id, ['approved' => true]);
        DB::table('group_user')->where('user_id', $anna->id)->where('group_id', $quiet->id)->update(['created_at' => now()->subDays(5)]);

        Post::create(['user_id' => $dana->id, 'group_id' => $haifa->id, 'body' => 'Старый пост', 'locale' => 'ru', 'created_at' => now()->subDays(3)]);
        Post::create(['user_id' => $dana->id, 'group_id' => $haifa->id, 'body' => '<p>Ярмарка в Бат-Галим</p>', 'locale' => 'ru', 'created_at' => now()->subHours(3)]);
        Post::create(['user_id' => $dana->id, 'group_id' => $haifa->id, 'body' => 'Автобус 115', 'locale' => 'ru', 'created_at' => now()->subHours(2)]);
        Post::create(['user_id' => $anna->id, 'group_id' => $haifa->id, 'body' => 'Мой пост', 'locale' => 'ru', 'created_at' => now()->subHours(2)]);

        $conversation = Conversation::between($anna, $dana);
        $this->actingAs($dana)->post("/messages/{$conversation->id}", ['body' => 'שלום, מה נשמע?']);
        $this->post("/messages/{$conversation->id}", ['body' => 'נתראה מחר']);

        $this->actingAs($anna)->get('/haverim')->assertOk()->assertInertia(fn ($page) => $page
            ->component('haverim/index')
            ->has('items', 3)
            ->where('items.0.type', 'chat')
            ->where('items.0.unread', 2)
            // The last line in the reader's language, with a flag for the language it was written in.
            ->where('items.0.last.body', '[ru] נתראה מחר')
            ->where('items.0.last.locale', 'he')
            ->where('items.1.type', 'group')
            ->where('items.1.slug', 'haifa')
            // Two posts by others since Anna last opened the group; her own does not count.
            ->where('items.1.unread', 2)
            ->where('items.1.last.body', 'Мой пост')
            ->where('items.2.slug', 'quiet')
            ->where('items.2.last', null)
            ->where('group', null)
            ->where('chat', null)
        );

        // Opening the group reads it, and shows its posts, its languages and no member count.
        $this->get('/haverim/groups/haifa')->assertOk()->assertInertia(fn ($page) => $page
            ->where('group.slug', 'haifa')
            ->where('group.is_member', true)
            ->where('group.languages.0.share', 100)
            ->missing('group.members_count')
            ->has('posts.data', 4)
            ->where('items.1.unread', 0)
        );

        // The chat, with the language each side writes in.
        $this->get("/haverim/chats/{$conversation->id}")->assertOk()->assertInertia(fn ($page) => $page
            ->where('chat.conversation.with.id', $dana->id)
            ->where('chat.languages.theirs', 'he')
            ->has('chat.messages', 2)
            ->where('items.0.unread', 0)
        );
    }

    public function test_a_group_can_be_muted_and_everything_marked_read()
    {
        $anna = User::factory()->create();
        $dana = User::factory()->create();
        $haifa = $this->group($dana, 'haifa');
        $haifa->members()->attach($anna->id, ['approved' => true]);
        DB::table('group_user')->where('user_id', $anna->id)->update(['created_at' => now()->subDay()]);
        Post::create(['user_id' => $dana->id, 'group_id' => $haifa->id, 'body' => 'Новость']);

        $this->actingAs($anna)->post('/haverim/groups/haifa/mute', ['muted' => true])->assertRedirect();
        $this->get('/haverim')->assertInertia(fn ($page) => $page->where('items.0.muted', true)->where('items.0.unread', 1));

        $this->post('/haverim/read')->assertRedirect();
        $this->get('/haverim')->assertInertia(fn ($page) => $page->where('items.0.unread', 0));
    }

    public function test_closed_groups_and_other_peoples_chats_stay_closed()
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $this->group($owner, 'secret', private: true);
        $conversation = Conversation::between($owner, User::factory()->create());

        $this->actingAs($stranger)->get('/haverim/groups/secret')->assertForbidden();
        $this->get("/haverim/chats/{$conversation->id}")->assertNotFound();
        // Not a member: nothing of it in the list.
        $this->get('/haverim')->assertInertia(fn ($page) => $page->has('items', 0));
    }
}
