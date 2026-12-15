<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Event;
use App\Models\Group;
use App\Models\Language;
use App\Models\Like;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Models\Video;
use App\Support\SiteMeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['seo.indexable' => true]);
    }

    public function test_each_page_names_its_address_in_every_language()
    {
        $this->get('/register?lang=he&utm_source=fb')
            ->assertSee('<link rel="canonical" href="'.route('register').'?lang=he">', false)
            ->assertSee('<link rel="alternate" hreflang="ar" href="'.route('register').'?lang=ar">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.route('register').'">', false)
            ->assertSee('<html translate="no" lang="he" dir="rtl" data-skin="club">', false);

        $this->get('/')->assertSee('<link rel="canonical" href="'.url('/').'/">', false);
    }

    public function test_a_post_names_only_the_languages_its_text_is_in()
    {
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'Привет', 'locale' => 'ru']);
        $this->translate($post, 'he');
        $this->translate($post, 'ar', 'an older text');
        $url = route('posts.show', $post);

        $this->get("/posts/{$post->id}?lang=he&utm_source=fb")
            ->assertSee('<link rel="canonical" href="'.$url.'?lang=he">', false)
            ->assertSee('<link rel="alternate" hreflang="ru" href="'.$url.'?lang=ru">', false)
            ->assertSee('<link rel="alternate" hreflang="he" href="'.$url.'?lang=he">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.$url.'">', false)
            // Arabic is the translation of an older version of the text; English there is none.
            ->assertDontSee('hreflang="ar"', false)
            ->assertDontSee('hreflang="en"', false)
            ->assertSee('<html translate="no" lang="he" dir="rtl" data-skin="club">', false);

        // The post under a menu in another language is the same text: it points to the plain address.
        $this->get("/posts/{$post->id}?lang=en")->assertSee('<link rel="canonical" href="'.$url.'">', false);
    }

    public function test_a_language_switched_off_drops_out_of_search_without_errors()
    {
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'Привет', 'locale' => 'ru']);
        $this->translate($post, 'he');
        $url = route('posts.show', $post);
        Language::where('code', 'he')->first()->update(['enabled' => false]);

        // Its old address (?lang=he) still opens the post, with no redirect, and points Google to the plain one.
        $this->get("/posts/{$post->id}?lang=he")->assertOk()
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertDontSee('hreflang="he"', false);
        $this->get('/sitemap-posts-1.xml')->assertOk()->assertDontSee('?lang=he', false);
    }

    public function test_pages_tell_search_engines_what_they_are()
    {
        $anna = User::factory()->create(['name' => 'Анна']);
        $this->get('/')->assertSee('"@type":"Organization"', false)->assertSee('"@type":"WebSite"', false);

        $post = Post::create(['user_id' => $anna->id, 'body' => '<p>Встречаемся</p><p>&lt;/script&gt;</p>', 'locale' => 'ru']);
        $this->get("/posts/{$post->id}")
            ->assertSee('<script type="application/ld+json">', false)
            ->assertSee('"@type":"SocialMediaPosting"', false)
            ->assertSee('"author":{"@type":"Person","name":"Анна","url":'.json_encode(route('people.show', $anna), JSON_UNESCAPED_SLASHES).'}', false)
            ->assertSee('"inLanguage":"ru"', false)
            ->assertDontSee('"@type":"Event"', false);
        // Text written by members never ends the script early.
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $this->get("/posts/{$post->id}")->getContent(), $script);
        $this->assertStringContainsString('\u003C/script\u003E', $script[1]);
        $this->assertContains('SocialMediaPosting', array_column(json_decode($script[1], true)['@graph'], '@type'));

        $event = Event::create(['user_id' => $anna->id, 'title' => 'Шаббат в парке', 'location' => 'Парк Хайфы', 'starts_at' => now()->addWeek()]);
        $invite = Post::create(['user_id' => $anna->id, 'type' => 'event', 'body' => '', 'event_id' => $event->id]);
        $this->get("/posts/{$invite->id}")
            ->assertSee('"@type":"Event"', false)
            ->assertSee('"name":"Шаббат в парке"', false)
            ->assertSee('"location":{"@type":"Place","name":"Парк Хайфы","address":"Парк Хайфы"}', false)
            ->assertSee('"startDate":"'.$event->starts_at->toAtomString().'"', false);
    }

    public function test_every_page_names_the_club_and_the_site_once()
    {
        foreach (['/', '/register', '/posts', '/contact'] as $path) {
            $graph = $this->graph($this->get($path)->getContent());
            $this->assertSame(['Organization', 'WebSite'], array_column($graph, '@type'), $path);
            $this->assertSame(SiteMeta::clubId(), $graph[1]['publisher']['@id']);
        }
    }

    public function test_a_discussion_carries_its_comments_and_counts_for_google()
    {
        $anna = User::factory()->create(['name' => 'Анна']);
        $boris = User::factory()->create(['name' => 'Борис']);
        $group = Group::create(['name' => 'Хайфа', 'slug' => 'haifa']);
        $post = Post::create(['user_id' => $anna->id, 'group_id' => $group->id, 'body' => '<p>Где купить халу?</p>', 'locale' => 'ru']);
        $question = Comment::create(['post_id' => $post->id, 'user_id' => $boris->id, 'body' => 'В пекарне на Герцль']);
        $reply = Comment::create(['post_id' => $post->id, 'user_id' => $anna->id, 'parent_id' => $question->id, 'body' => 'Спасибо!']);
        Like::create(['user_id' => $boris->id, 'type' => 'like', 'likeable_type' => 'post', 'likeable_id' => $post->id]);

        $html = $this->get("/posts/{$post->id}")->assertOk()->getContent();
        $node = collect($this->graph($html))->firstWhere('@type', 'DiscussionForumPosting');
        $this->assertNotNull($node);
        $this->assertSame('Где купить халу?', $node['text']);
        $this->assertSame(['@type' => 'Person', 'name' => 'Анна', 'url' => route('people.show', $anna)], $node['author']);
        $this->assertSame(['@id' => SiteMeta::siteId()], $node['isPartOf']);
        $this->assertSame(2, $node['commentCount']);
        $this->assertSame([
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/LikeAction', 'userInteractionCount' => 1],
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => 2],
        ], $node['interactionStatistic']);
        // The comment with its reply inside it, as the page shows them.
        $this->assertCount(1, $node['comment']);
        $this->assertSame('В пекарне на Герцль', $node['comment'][0]['text']);
        $this->assertSame('Борис', $node['comment'][0]['author']['name']);
        $this->assertSame(route('posts.show', $post).'#comment-'.$question->id, $node['comment'][0]['url']);
        $this->assertSame('Спасибо!', $node['comment'][0]['comment'][0]['text']);
        // And in the page's own text, for robots that don't run JavaScript.
        $this->assertStringContainsString('<article id="comment-'.$reply->id.'">', $html);
        $this->assertStringContainsString('В пекарне на Герцль', $html);

        // Outside a group a post is a social media post.
        $news = Post::create(['user_id' => $anna->id, 'body' => 'Новости']);
        $this->assertSame('SocialMediaPosting', collect($this->graph($this->get("/posts/{$news->id}")->getContent()))->last()['@type']);
    }

    /** @return list<array<string, mixed>> */
    private function graph(string $html): array
    {
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $script);

        return json_decode($script[1], true)['@graph'];
    }

    public function test_new_public_posts_are_announced_to_indexnow()
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);
        $anna = User::factory()->create();
        $key = SiteMeta::indexNowKey();

        $this->get("/$key.txt")->assertOk()->assertContent($key);
        $this->get('/0123456789abcdef.txt')->assertNotFound();

        $this->actingAs($anna)->post('/posts', ['body' => 'Всем привет'])->assertRedirect();
        $post = Post::latest('id')->first();
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.indexnow.org/indexnow'
            && $request['key'] === $key && $request['host'] === parse_url(url('/'), PHP_URL_HOST)
            && in_array(route('posts.show', $post), $request['urlList'], true));

        // Posts for friends only, and a test copy of the site, announce nothing.
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);
        $this->post('/posts', ['body' => 'Друзьям', 'audience' => 'friends']);
        config(['seo.indexable' => false]);
        $this->post('/posts', ['body' => 'Тест']);
        Http::assertNothingSent();
        $this->get("/$key.txt")->assertNotFound();
    }

    public function test_guests_can_page_through_all_public_posts()
    {
        $author = User::factory()->create();
        $oldest = Post::create(['user_id' => $author->id, 'body' => 'Самый первый', 'created_at' => now()->subYear()]);
        foreach (range(1, 50) as $n) {
            Post::create(['user_id' => $author->id, 'body' => "Пост $n", 'created_at' => now()->subDays(60 - $n)]);
        }
        $friends = Post::create(['user_id' => $author->id, 'body' => 'Друзьям', 'audience' => 'friends']);

        $this->get('/')->assertSee('href="'.route('posts.archive').'"', false);
        $this->get('/posts')->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('posts.archive').'">', false)
            ->assertSee('href="'.route('posts.archive.page', 2).'"', false)
            ->assertDontSee('href="'.route('posts.show', $oldest).'"', false)
            ->assertDontSee('href="'.route('posts.show', $friends).'"', false);
        $this->get('/posts/page/2')->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('posts.archive.page', 2).'">', false)
            ->assertSee('href="'.route('posts.show', $oldest).'"', false)
            ->assertSee('href="'.route('posts.archive').'"', false);
        $this->get('/posts/page/1')->assertRedirect(route('posts.archive'))->assertStatus(301);
        $this->get('/posts/page/3')->assertNotFound();
        $this->get('/sitemap-pages.xml')->assertSee('<loc>'.route('posts.archive').'?lang=he</loc>', false);

        $this->actingAs($author)->get('/posts')->assertRedirect(route('dashboard'));
    }

    public function test_pages_carry_their_title_and_text_without_javascript()
    {
        $post = Post::create(['user_id' => User::factory()->create(['name' => 'Анна'])->id, 'body' => '<p>Шаббат в парке в пятницу</p>']);

        $this->get("/posts/{$post->id}")
            ->assertSee('<title inertia>Анна: Шаббат в парке в пятницу</title>', false)
            ->assertSee('<h1>Анна: Шаббат в парке в пятницу</h1>', false)
            ->assertSee('<p>Шаббат в парке в пятницу</p>', false);

        // The home page links its latest posts, so search engines find them.
        $this->get('/')->assertSee('href="'.route('posts.show', $post).'"', false);

        $page = Page::create(['slug' => 'about', 'published' => true, 'content' => ['ru' => ['title' => 'О клубе', 'body' => '<p>Мы клуб</p>']]]);
        $this->get('/p/about?lang=ru')->assertSee('<title inertia>О клубе - anahnu.club</title>', false)
            ->assertSee('<meta name="description" content="Мы клуб">', false);
    }

    public function test_sign_in_forms_and_test_copies_stay_out_of_search()
    {
        $this->get('/login')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get('/register')->assertDontSee('noindex', false);

        config(['seo.indexable' => false]);
        $this->get('/register')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get('/robots.txt')->assertOk()->assertSee("Disallow: /\n", false);
    }

    public function test_the_site_answers_at_its_main_address_only()
    {
        config(['app.url' => 'https://anahnu.club']);

        $this->get('http://www.anahnu.club/posts?lang=he')->assertStatus(301)->assertRedirect('https://anahnu.club/posts?lang=he');
        $this->get('http://anahnu.club/posts')->assertOk();

        // A test copy answers wherever it is opened.
        config(['seo.indexable' => false]);
        $this->get('http://www.anahnu.club/posts')->assertOk();
    }

    public function test_robots_txt_points_to_the_sitemap_and_keeps_private_parts_out()
    {
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Disallow: /admin')
            ->assertSee('Disallow: /messages')
            ->assertSee('Sitemap: '.route('sitemap'));
    }

    public function test_robots_txt_leaves_link_card_pictures_open()
    {
        $robots = $this->get('/robots.txt')->assertOk()->getContent();

        // Google's rule: a line closes every address that begins with it; "$" marks the end.
        $closed = function (string $path) use ($robots) {
            preg_match_all('~^Disallow: (\S+)$~m', $robots, $rules);
            foreach ($rules[1] as $rule) {
                $exact = str_ends_with($rule, '$');
                $rule = rtrim($rule, '$');
                if ($exact ? $path === $rule : str_starts_with($path, $rule)) {
                    return true;
                }
            }

            return false;
        };

        $this->assertTrue($closed('/link-preview'));
        $this->assertFalse($closed('/link-previews/1170/image'));
        $this->assertTrue($closed('/admin/users'));
        $this->assertFalse($closed('/posts/596'));
    }

    public function test_members_pages_send_google_to_an_open_noindex_sign_in_page()
    {
        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $member = User::factory()->create();

        // A guest (Google too) opening a profile is sent to sign in. Were /login closed in robots.txt,
        // Google would list the profile as blocked by robots.txt; open, it reads the noindex.
        $this->get(route('people.show', $member))->assertRedirect('/login');
        foreach (['/login', '/forgot-password', '/reset-password', '/verify-email', '/people'] as $path) {
            $this->assertDoesNotMatchRegularExpression('~^Disallow: '.preg_quote($path, '~').'\b~m', $robots);
        }
        $this->get('/login')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get('/forgot-password')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_the_sitemap_lists_pages_in_every_language_and_posts_in_theirs()
    {
        $author = User::factory()->create();
        $public = Post::create(['user_id' => $author->id, 'body' => 'Всем', 'locale' => 'ru']);
        $this->translate($public, 'en');
        $this->translate($public, 'he', 'an older text');
        $photos = Post::create(['user_id' => $author->id, 'type' => 'photo', 'body' => '']);
        $friends = Post::create(['user_id' => $author->id, 'body' => 'Друзьям', 'audience' => 'friends']);
        $secret = Group::create(['name' => 'Secret', 'slug' => 'secret', 'is_private' => true]);
        $hidden = Post::create(['user_id' => $author->id, 'group_id' => $secret->id, 'body' => 'Своим']);
        Page::create(['slug' => 'club-rules', 'published' => true, 'content' => ['ru' => ['title' => 'Правила', 'body' => '…']]]);

        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>'."\n<sitemapindex", $this->get('/sitemap.xml')->getContent());
        $this->get('/sitemap.xml')->assertOk()
            ->assertSee(route('sitemap.pages'), false)
            ->assertSee(route('sitemap.posts', 1), false);

        $this->get('/sitemap-pages.xml')->assertOk()
            ->assertSee('<loc>'.route('pages.show', 'club-rules').'?lang=he</loc>', false)
            ->assertSee('<loc>'.url('/').'/</loc>', false);

        $this->get('/sitemap-posts-1.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.route('posts.show', $public).'?lang=ru</loc>', false)
            ->assertSee('<loc>'.route('posts.show', $public).'?lang=en</loc>', false)
            ->assertDontSee(route('posts.show', $public).'?lang=he', false)
            ->assertDontSee(route('posts.show', $public).'?lang=ar', false)
            ->assertSee('hreflang="x-default" href="'.route('posts.show', $public).'"', false)
            // A post without words is listed once, at its plain address.
            ->assertSee('<loc>'.route('posts.show', $photos).'</loc>', false)
            ->assertDontSee(route('posts.show', $photos).'?lang=', false)
            ->assertDontSee(route('posts.show', $friends).'<', false)
            ->assertDontSee(route('posts.show', $hidden).'<', false);
    }

    public function test_old_site_addresses_lead_to_the_same_content_here()
    {
        $member = User::factory()->create(['username' => 'ivan']);
        $group = Group::create(['name' => 'Хайфа', 'slug' => 'haifa']);
        $discussion = Post::create(['user_id' => $member->id, 'group_id' => $group->id, 'body' => 'Тема', 'legacy_source' => 'discussion', 'legacy_id' => 7]);
        $wall = Post::create(['user_id' => $member->id, 'body' => 'Стена', 'legacy_source' => 'activity', 'legacy_id' => 55]);
        $video = Video::create(['user_id' => $member->id, 'title' => 'Клип', 'provider' => 'youtube', 'provider_id' => 'x', 'url' => 'https://youtu.be/x', 'legacy_source' => 'jomsocial_video', 'legacy_id' => 9]);

        // A member is taken to the same group, post, video or profile here.
        $this->actingAs($member);
        $this->get("/community/groups/viewgroup/{$group->id}-haifa.html")->assertRedirect(route('groups.show', $group))->assertStatus(301);
        $this->get('/community/groups/viewdiscussion/7-tema.html')->assertRedirect(route('posts.show', $discussion));
        $this->get('/index.php?option=com_community&view=groups&task=viewdiscussion&topicid=7')->assertRedirect(route('posts.show', $discussion));
        $this->get('/community/profile.html?actid=55')->assertRedirect(route('posts.show', $wall));
        $this->get('/community/videos/video/9-klip.html')->assertRedirect(route('videos.show', $video));
        $this->get("/community/{$member->id}-ivan/profile.html")->assertRedirect(route('people.show', $member));
        $this->get("/he/community/{$member->id}-ivan.html")->assertRedirect(route('people.show', $member).'?lang=he');
        // The old site's menu was "jomsocial"; a member's part after it counts whatever their name.
        $this->get("/en/jomsocial/{$member->id}-someone-else/events.html")->assertRedirect(route('people.show', $member).'?lang=en');
        $this->get('/jomsocial/groups.html?sort=featured')->assertRedirect(route('groups.index'));
        // An event that is not here is gone, not the list of events.
        $this->get('/he/jomsocial/events/viewguest.html?eventid=999&type=1')->assertStatus(410);
        auth()->logout();

        // A guest (Google too) is sent only where a guest sees the content: a public post. Profiles,
        // groups, videos and the old lists would show a guest the sign-in form, which Google counted as
        // soft 404s or as blocked by robots.txt (/login, /search): for a guest they are gone.
        $this->get('/community/profile.html?actid=55')->assertRedirect(route('posts.show', $wall))->assertStatus(301);
        $this->get("/community/groups/viewgroup/{$group->id}-haifa.html")->assertStatus(410);
        $this->get('/community/videos/video/9-klip.html')->assertStatus(410);
        $this->get("/jomsocial/{$member->id}-ivan/profile.html")->assertStatus(410);
        $this->get("/en/jomsocial/{$member->id}-ivan/events.html")->assertStatus(410);
        $this->get('/jomsocial/photos/album.html?albumid=54&pageid=1')->assertStatus(410);
        $this->get('/jomsocial/search/field.html?FIELD_LOCATION=New%20York')->assertStatus(410);
        $this->get('/jomsocial/groups/viewbulle.html?language=ru-RU&sort=mostactive&start=12')->assertStatus(410);
        $this->get('/groups.html?language=ru-RU&sort=oldest&start=24')->assertStatus(410);
        $this->get('/jomsocial/register.html')->assertRedirect(route('register'));

        // An old article that only looks like a member's address, and old pages with nothing here,
        // are gone (410): search engines drop them, where a redirect home counted as a soft 404.
        $this->get("/news/{$member->id}-about-us.html")->assertStatus(410)->assertSee(route('home'), false);
        $this->get('/index.php?option=com_content&view=article&id=3')->assertStatus(410);
        $this->get('/jomsocial/999-gone/profile.html')->assertStatus(410);

        // There are no feeds here: old ones are gone too, even when they name a group that exists.
        $this->get("/jomsocial/events.feed?groupid={$group->id}")->assertStatus(410);
        $this->get('/jomsocial/groups/viewdiscussion/7-tema.feed')->assertStatus(410);
        // The forms Search Console listed: a member's part, several groups, a language prefix (also one
        // switched off since), Cyrillic in the address. Each answers 410 at once, no redirect.
        foreach (['/jomsocial/188-victor-letopan/groups/viewmylatestdiscussions.feed?groupids=40,41',
            '/en/jomsocial/events.feed?groupid=71', '/jomsocial/videos.feed?groupid=102', '/jomsocial/photos.feed?groupid=104',
            '/jomsocial/groups/viewbulletins.feed?groupid=104', '/ar/jomsocial/groups/viewbulletins.feed?groupid=1',
            '/tg/jomsocial/photos.feed?groupid=49', '/jomsocial/groups/viewdiscussion/'.rawurlencode('89-диссертация-по-юриспруденции').'.feed',
            '/jomsocial/events.feed?groupid=54&format=feed&type=rss'] as $old) {
            $this->get($old)->assertStatus(410);
        }

        // The old home page in a language is the home page in it; its other pages with nothing here are gone.
        $this->get('/ru')->assertRedirect(route('home').'/?lang=ru')->assertStatus(301);
        $this->get('/he/kontakty')->assertStatus(410);

        // Addresses that were never the old site's are simply not found.
        $this->get('/no-such-page')->assertNotFound();
    }

    /** A translation of the post's current text, or of another one (then it is out of date). */
    private function translate(Post $post, string $locale, ?string $of = null): void
    {
        $post->contentTranslations()->create(['field' => 'body', 'locale' => $locale, 'text' => "[$locale]", 'provider' => 'test',
            'source_hash' => hash('sha256', $of ?? $post->body)]);
    }
}
