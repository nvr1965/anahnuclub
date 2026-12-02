<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace Tests\Feature;

use App\Models\AutopostItem;
use App\Models\Group;
use App\Models\LinkPreview;
use App\Models\Post;
use App\Models\User;
use App\Support\NewsDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AutopostTest extends TestCase
{
    use RefreshDatabase;

    private function send(array $data, string $token = 'secret')
    {
        return $this->withToken($token)->postJson('/api/autopost', $data);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Posting each news at once; the evening digest has its own tests below.
        config(['services.autopost.token' => 'secret', 'services.autopost.user' => 'news@nofinfo.com', 'services.autopost.digest' => false]);
    }

    public function test_the_news_waits_for_one_evening_digest_of_the_day()
    {
        config(['services.autopost.digest' => true, 'services.autopost.digest_size' => 3]);
        $bot = User::factory()->create(['email' => 'news@nofinfo.com', 'locale' => 'ru']);
        Carbon::setTestNow(Carbon::parse('2026-11-29 09:00', 'Asia/Jerusalem'));

        $this->send(['text' => 'Ракета упала в Ноф-ха-Галиль', 'url' => 'https://nofinfo.com/?id=1&lang=ru'])->assertStatus(202)->assertJsonPath('queued', true);
        $this->send(['text' => 'Ракета упала в Ноф-ха-Галиль', 'url' => 'https://nofinfo.com/?id=1&lang=ru'])->assertJsonPath('duplicate', true);
        $this->send(['text' => 'Новая школа открылась в городе', 'url' => 'https://nofinfo.com/?id=2&lang=ru',
            'card_title' => 'Новая школа', 'card_image' => 'https://img.example.com/2.jpg'])->assertStatus(202);
        $this->send(['text' => 'Дороги перекроют в пятницу', 'url' => 'https://nofinfo.com/?id=3&lang=ru'])->assertStatus(202);
        $this->send(['text' => 'Концерт в парке вечером', 'url' => 'https://nofinfo.com/?id=4&lang=ru'])->assertStatus(202);
        $this->assertSame(0, Post::count());

        // Before eight in the evening nothing goes out.
        Carbon::setTestNow(Carbon::parse('2026-11-29 19:55', 'Asia/Jerusalem'));
        $this->assertSame([], NewsDigest::publishIfDue());

        Carbon::setTestNow(Carbon::parse('2026-11-29 20:00', 'Asia/Jerusalem'));
        $posts = NewsDigest::publishIfDue();
        $this->assertCount(1, $posts);
        $post = $posts[0]->fresh();
        $this->assertSame($bot->id, $post->user_id);
        $this->assertStringContainsString('Главное за день, 29 ноября', $post->body);
        // The three newest; the one with a picture first, as the card under the post.
        $this->assertSame('https://nofinfo.com/?id=2&lang=ru', $post->link_url);
        $this->assertStringContainsString('Новая школа', $post->body);
        $this->assertStringContainsString('Дороги перекроют', $post->body);
        $this->assertStringContainsString('Концерт в парке', $post->body);
        $this->assertStringNotContainsString('Ракета', $post->body);
        $this->assertLessThan(mb_strpos($post->body, 'Дороги'), mb_strpos($post->body, 'Новая школа'));

        // Once a day: later rounds of the evening post nothing more, the news of the night waits for tomorrow.
        Carbon::setTestNow(Carbon::parse('2026-11-29 20:30', 'Asia/Jerusalem'));
        $this->send(['text' => 'Поздняя новость', 'url' => 'https://nofinfo.com/?id=5&lang=ru'])->assertStatus(202);
        $this->assertSame([], NewsDigest::publishIfDue());
        Carbon::setTestNow(Carbon::parse('2026-11-30 20:05', 'Asia/Jerusalem'));
        $this->assertCount(1, $next = NewsDigest::publishIfDue());
        $this->assertStringContainsString('Поздняя новость', $next[0]->body);
        $this->assertSame(2, Post::count());
    }

    public function test_the_sites_own_roundup_is_never_a_line_under_our_heading()
    {
        config(['services.autopost.digest' => true]);
        User::factory()->create(['email' => 'news@nofinfo.com', 'locale' => 'ru']);
        $roundup = ['text' => "Главное за ночь • NofInfo\nAIPAC и Ортодоксальный союз выступили с заявлением", 'url' => 'https://nofinfo.com/?lang=ru&utm_source=anahnu',
            'card_title' => 'Главное за ночь • NofInfo', 'card_description' => 'AIPAC и Ортодоксальный союз выступили с заявлением'];

        // Only a round-up came: it goes out as it is, its heading, text and card agree.
        $this->send($roundup)->assertStatus(202);
        $post = NewsDigest::publish()[0];
        $this->assertStringNotContainsString('Главное за день', $post->body);
        $this->assertStringContainsString('Главное за ночь', $post->body);
        $this->assertStringContainsString('AIPAC', $post->body);
        $this->assertSame('https://nofinfo.com/?lang=ru&utm_source=anahnu', $post->link_url);

        // The next round-up to the same front page is a new one, not a repeat; beside news it is left out of the list.
        $this->send(['text' => "Главное за день • NofInfo\nДругое", 'url' => $roundup['url']])->assertStatus(202)->assertJsonMissing(['duplicate' => true]);
        $this->send(['text' => 'Новая школа открылась в городе', 'url' => 'https://nofinfo.com/?id=2&lang=ru'])->assertStatus(202);
        $digest = NewsDigest::publish()[0];
        $this->assertStringContainsString('Главное за день', $digest->body);
        $this->assertStringContainsString('Новая школа', $digest->body);
        $this->assertStringNotContainsString('NofInfo', $digest->body);
    }

    public function test_a_digest_already_out_of_a_roundup_only_gets_its_own_text()
    {
        $bot = User::factory()->create(['email' => 'news@nofinfo.com', 'locale' => 'ru']);
        $post = Post::create(['user_id' => $bot->id, 'type' => 'status', 'body' => 'Главное за день, 2 декабря<br><br>• Главное за ночь • NofInfo<br>https://nofinfo.com/?lang=ru']);
        AutopostItem::create(['text' => "Главное за ночь • NofInfo\nAIPAC выступил", 'url' => 'https://nofinfo.com/?lang=ru', 'url_hash' => 'x',
            'card_title' => 'Главное за ночь • NofInfo', 'post_id' => $post->id, 'digested_at' => now()]);

        $this->assertSame(1, NewsDigest::repairRoundupDigests());
        $this->assertStringNotContainsString('Главное за день', $post->fresh()->body);
        $this->assertStringContainsString('AIPAC выступил', $post->fresh()->body);
        $this->assertSame(0, NewsDigest::repairRoundupDigests());
    }

    public function test_a_digest_for_each_language_the_site_sends()
    {
        config(['services.autopost.digest' => true]);
        User::factory()->create(['email' => 'news@nofinfo.com', 'locale' => 'ru']);
        $this->send(['text' => 'Сегодня в городе открыли новый парк для детей и взрослых', 'url' => 'https://nofinfo.com/?id=1&lang=ru']);
        $this->send(['text' => 'היום נפתח בעיר פארק חדש לילדים ולמבוגרים', 'url' => 'https://nofinfo.com/?id=1&lang=he']);

        $posts = NewsDigest::publish();

        $this->assertCount(2, $posts);
        $this->assertEqualsCanonicalizing(['ru', 'he'], collect($posts)->pluck('locale')->all());
        $this->assertStringContainsString('עיקרי היום', collect($posts)->firstWhere('locale', 'he')->body);
    }

    public function test_a_news_item_becomes_a_public_post_with_its_link()
    {
        $bot = User::factory()->create(['email' => 'news@nofinfo.com']);

        $this->send(['text' => 'Ракета упала в Ноф-ха-Галиль', 'url' => 'https://nofinfo.com/?id=5&lang=ru'])
            ->assertCreated()->assertJsonPath('id', Post::first()->id);

        $post = Post::first();
        $this->assertSame($bot->id, $post->user_id);
        $this->assertSame('public', $post->audience);
        $this->assertSame('https://nofinfo.com/?id=5&lang=ru', $post->link_url);
        $this->assertStringContainsString('Ракета упала', $post->body);
    }

    public function test_the_card_is_for_the_link_sent_even_when_the_text_has_another()
    {
        User::factory()->create(['email' => 'news@nofinfo.com']);
        $this->send(['text' => "Новость\n\nПодробнее: https://www.jpost.com/israel-news/1", 'url' => 'https://nofinfo.com/?id=9'])->assertCreated();

        $this->assertSame('https://nofinfo.com/?id=9', Post::first()->link_url);
        $this->send(['text' => 'Новость', 'url' => 'https://nofinfo.com/?id=9'])->assertJsonPath('duplicate', true);
    }

    public function test_the_card_sent_with_the_post_is_used_as_is()
    {
        User::factory()->create(['email' => 'news@nofinfo.com']);
        $this->send([
            'text' => 'Новость', 'url' => 'https://nofinfo.com/?id=10',
            'card_title' => 'Заголовок', 'card_description' => 'Описание', 'card_image' => 'https://img.example.com/a.jpg',
        ])->assertCreated();

        $card = LinkPreview::where('url', 'https://nofinfo.com/?id=10')->first();
        $this->assertSame('Заголовок', $card->title);
        $this->assertSame('https://img.example.com/a.jpg', $card->image);
        $this->assertSame('https://nofinfo.com/?id=10', Post::first()->link_url);
    }

    public function test_the_same_link_twice_stays_one_post()
    {
        User::factory()->create(['email' => 'news@nofinfo.com']);
        $this->send(['text' => 'Новость', 'url' => 'https://nofinfo.com/?id=7'])->assertCreated();
        $this->send(['text' => 'Новость', 'url' => 'https://nofinfo.com/?id=7'])->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, Post::count());
    }

    public function test_posts_go_to_the_group_when_one_is_set()
    {
        User::factory()->create(['email' => 'news@nofinfo.com']);
        $group = Group::create(['name' => 'Новости', 'slug' => 'news']);
        config(['services.autopost.group' => $group->id]);

        $this->send(['text' => 'Новость', 'url' => 'https://nofinfo.com/?id=8'])->assertCreated();
        $this->assertSame($group->id, Post::first()->group_id);
    }

    public function test_a_wrong_or_missing_key_is_refused()
    {
        User::factory()->create(['email' => 'news@nofinfo.com']);
        $this->send(['text' => 'x', 'url' => 'https://nofinfo.com/'], 'wrong')->assertForbidden();
        config(['services.autopost.token' => '']);
        $this->send(['text' => 'x', 'url' => 'https://nofinfo.com/'], '')->assertForbidden();
        $this->assertSame(0, Post::count());
    }

    public function test_only_web_links_are_taken()
    {
        User::factory()->create(['email' => 'news@nofinfo.com']);
        $this->send(['text' => 'x', 'url' => 'javascript:alert(1)'])->assertUnprocessable();
    }
}
