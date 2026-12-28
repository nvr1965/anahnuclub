<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

use App\Http\Controllers\Admin;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\AutopostController;
use App\Http\Controllers\BlockController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\ClipController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CountsController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupInviteController;
use App\Http\Controllers\GroupRoleController;
use App\Http\Controllers\HashtagController;
use App\Http\Controllers\HaverimController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\LinkImageController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MomentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\SkinController;
use App\Http\Controllers\UiModeController;
use App\Http\Controllers\TranslationController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/', [FeedController::class, 'welcome'])->name('home');

// Old posts point at pictures of the Joomla site (/images/...); the import copied them into storage.
Route::get('images/{path}', function (string $path) {
    abort_unless(! str_contains($path, '..') && is_file(storage_path("app/public/joomla/images/$path")), 404);

    return redirect('/storage/joomla/images/'.$path, 301);
})->where('path', '.*');

// The old address of a shared link's picture: sends the browser to the picture on its own site.
Route::get('link-previews/{linkPreview}/image', LinkImageController::class)->middleware('throttle:120,1')->name('link-previews.image');

// News from our other sites (nofinfo.com), sent by their servers with a secret key.
Route::post('api/autopost', AutopostController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('autopost');

// For search engines.
Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SeoController::class, 'index'])->name('sitemap');
Route::get('sitemap-pages.xml', [SeoController::class, 'pages'])->name('sitemap.pages');
Route::get('sitemap-posts-{part}.xml', [SeoController::class, 'posts'])->whereNumber('part')->name('sitemap.posts');
Route::get('{key}.txt', [SeoController::class, 'indexNowKey'])->where('key', '[A-Za-z0-9-]{8,128}')->name('indexnow.key');

Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');
Route::post('skin', [SkinController::class, 'update'])->middleware('throttle:30,1')->name('skin.update');
// From the service worker, which has no session token: the old subscription address proves the device.
Route::post('push/subscriptions/renew', [PushController::class, 'renew'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->middleware('throttle:10,1')->name('push.renew');
Route::post('translations', TranslationController::class)->middleware('throttle:60,1')->name('translations');

// Open to anyone with the link, so posts can be shared outside the club; guests can page through them all.
Route::get('posts', [FeedController::class, 'archive'])->name('posts.archive');
Route::get('posts/page/{page}', [FeedController::class, 'archive'])->whereNumber('page')->name('posts.archive.page');
Route::get('posts/{post}', [PostController::class, 'show'])->name('posts.show');
// Every post with a #hashtag; guests see the public ones.
Route::get('hashtag/{tag}', [HashtagController::class, 'show'])->where('tag', '[^/]+')->name('hashtags.show');
// A public post for other sites to show in an <iframe>.
Route::get('embed/posts/{post}', [EmbedController::class, 'post'])->whereNumber('post')->name('embed.post');

Route::get('p/{page}', [PageController::class, 'show'])->name('pages.show');
Route::get('contact', [ContactController::class, 'create'])->name('contact');
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:10,1')->name('contact.store');
// "Report" on a post or a comment, for members and guests alike.
Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:10,1')->name('reports.store');

// For members; a guest opening a shared link gets the sign-in page with the link's card (PreviewForGuests).
Route::middleware(['preview.guest', 'verified', 'rules'])->group(function () {
    Route::get('groups/{group}', [GroupController::class, 'show'])->name('groups.show');
    Route::get('videos/{video}', [VideoController::class, 'show'])->name('videos.show');
    Route::get('events/{event}', [EventController::class, 'show'])->name('events.show');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('welcome', [WelcomeController::class, 'show'])->name('welcome');
    Route::post('welcome', [WelcomeController::class, 'accept'])->name('welcome.accept');
    // The badges' numbers alone, for an open tab's refresh (see HandleInertiaRequests::counts).
    Route::get('counts', CountsController::class)->name('counts');
});

// Addresses marked fetch.only give data to the site's own pages; opened directly in the browser they are "not found" except for admins (FetchOnly).
Route::middleware(['auth', 'verified', 'rules'])->group(function () {
    Route::get('feed', FeedController::class)->name('dashboard');
    Route::get('search', SearchController::class)->name('search');
    Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
    Route::post('groups', [GroupController::class, 'store'])->middleware('throttle:5,60')->name('groups.store');
    Route::post('groups/{group}/join', [GroupController::class, 'join'])->name('groups.join');
    Route::put('groups/{group}', [GroupController::class, 'update'])->name('groups.update');
    Route::delete('groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
    Route::post('groups/{group}/members/{user}/approve', [GroupController::class, 'approve'])->name('groups.members.approve');
    Route::delete('groups/{group}/members/{user}', [GroupController::class, 'removeMember'])->name('groups.members.destroy');
    Route::get('groups/{group}/invite', [GroupInviteController::class, 'candidates'])->middleware('fetch.only')->name('groups.invite.candidates');
    Route::post('groups/{group}/invite', [GroupInviteController::class, 'store'])->middleware('throttle:30,60')->name('groups.invite.store');
    Route::post('groups/{group}/invitations/{invitation}/accept', [GroupInviteController::class, 'accept'])->name('groups.invitations.accept');
    Route::delete('groups/{group}/invitations/{invitation}', [GroupInviteController::class, 'decline'])->name('groups.invitations.destroy');
    Route::post('groups/{group}/offers', [GroupRoleController::class, 'offer'])->name('groups.offers.store');
    Route::post('groups/{group}/offers/{offer}/accept', [GroupRoleController::class, 'accept'])->name('groups.offers.accept');
    Route::delete('groups/{group}/offers/{offer}', [GroupRoleController::class, 'cancel'])->name('groups.offers.destroy');
    Route::delete('groups/{group}/roles/{user}', [GroupRoleController::class, 'demote'])->name('groups.roles.destroy');

    Route::post('posts', [PostController::class, 'store'])->name('posts.store');
    Route::get('share', ShareController::class)->name('share');
    // Sharing a post inside the club: to one's own feed, a group, or a friend's profile.
    Route::post('posts/{post}/share', [PostController::class, 'share'])->middleware('throttle:30,1')->name('posts.share');
    Route::get('share/groups', [PostController::class, 'shareTargets'])->middleware('fetch.only')->name('posts.share.groups');
    Route::get('link-preview', [PostController::class, 'linkPreview'])->middleware('throttle:30,1')->middleware('fetch.only')->name('links.preview');
    Route::delete('posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
    Route::post('posts/{post}/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::patch('comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::patch('posts/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::delete('posts/{post}/tag', [PostController::class, 'untag'])->name('posts.untag');
    Route::get('hashtags/suggest', [HashtagController::class, 'suggest'])->middleware('fetch.only')->name('hashtags.suggest');
    Route::post('posts/{post}/pin/{place}', [PostController::class, 'pin'])->whereIn('place', ['feed', 'profile', 'group'])->name('posts.pin');

    Route::get('people', [PeopleController::class, 'index'])->name('people.index');
    Route::get('people/{user}', [PeopleController::class, 'show'])->name('people.show');
    Route::patch('profile/about', [PeopleController::class, 'update'])->name('people.update');
    Route::post('profile/avatar', [PeopleController::class, 'avatar'])->name('people.avatar');
    Route::post('profile/cover', [PeopleController::class, 'cover'])->name('people.cover');
    Route::get('profile/photos', [PeopleController::class, 'myPhotos'])->middleware('fetch.only')->name('people.photos.mine');
    Route::get('profile/gallery', [PeopleController::class, 'gallery'])->middleware('fetch.only')->name('people.gallery');

    Route::get('friends', [FriendController::class, 'index'])->name('friends.index');
    Route::get('friends/list', [FriendController::class, 'list'])->middleware('fetch.only')->name('friends.list');
    Route::get('friends/requests', [FriendController::class, 'requests'])->name('friends.requests');
    Route::get('friends/suggestions', [FriendController::class, 'suggestions'])->name('friends.suggestions');
    Route::get('friends/all', [FriendController::class, 'all'])->name('friends.all');
    Route::get('friends/birthdays', [FriendController::class, 'birthdays'])->name('friends.birthdays');
    Route::get('friends/lists', [FriendController::class, 'lists'])->name('friends.lists');
    Route::post('friends/lists', [FriendController::class, 'storeList'])->name('friends.lists.store');
    Route::patch('friends/lists/{friendList}', [FriendController::class, 'updateList'])->name('friends.lists.update');
    Route::delete('friends/lists/{friendList}', [FriendController::class, 'destroyList'])->name('friends.lists.destroy');
    Route::post('friends/lists/{friendList}/people/{user}', [FriendController::class, 'addToList'])->name('friends.lists.add');
    Route::delete('friends/lists/{friendList}/people/{user}', [FriendController::class, 'removeFromList'])->name('friends.lists.remove');
    Route::post('people/{user}/dismiss', [FriendController::class, 'dismiss'])->name('friends.dismiss');
    Route::post('people/{user}/friend', [FriendController::class, 'store'])->name('friends.store');
    Route::delete('people/{user}/friend', [FriendController::class, 'destroy'])->name('friends.destroy');
    Route::post('people/{user}/block', [BlockController::class, 'blockUser'])->name('blocks.user');
    Route::delete('people/{user}/block', [BlockController::class, 'unblockUser'])->name('blocks.user.destroy');
    Route::post('groups/{group}/block', [BlockController::class, 'blockGroup'])->name('blocks.group');
    Route::delete('groups/{group}/block', [BlockController::class, 'unblockGroup'])->name('blocks.group.destroy');

    Route::get('push/key', [PushController::class, 'key'])->middleware('fetch.only')->name('push.key');
    Route::post('push/subscriptions', [PushController::class, 'store'])->middleware('throttle:20,1')->name('push.store');
    Route::delete('push/subscriptions', [PushController::class, 'destroy'])->name('push.destroy');
    Route::post('push/test', [PushController::class, 'test'])->middleware('throttle:10,1')->name('push.test');
    // The Haverim mode (App\Support\UiModes): groups and chats in one list.
    Route::post('ui-mode', [UiModeController::class, 'update'])->middleware('throttle:30,1')->name('ui-mode.update');
    Route::get('haverim', [HaverimController::class, 'index'])->name('haverim.index');
    Route::post('haverim/read', [HaverimController::class, 'readAll'])->name('haverim.read');
    Route::get('haverim/groups/{group}', [HaverimController::class, 'group'])->name('haverim.group');
    Route::post('haverim/groups/{group}/mute', [HaverimController::class, 'mute'])->name('haverim.mute');
    Route::get('haverim/chats/{conversation}', [HaverimController::class, 'chat'])->name('haverim.chat');
    Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('messages/latest', [MessageController::class, 'latest'])->middleware('fetch.only')->name('messages.latest');
    Route::post('messages/read', [MessageController::class, 'readAll'])->name('messages.read');
    Route::get('messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
    Route::get('messages/{conversation}/popup', [MessageController::class, 'popup'])->middleware('fetch.only')->name('messages.popup');
    Route::post('messages/{conversation}', [MessageController::class, 'store'])->middleware('throttle:30,1')->name('messages.store');
    Route::get('messages/files/{attachment}', [MessageController::class, 'file'])->name('messages.files');
    Route::post('people/{user}/message', [MessageController::class, 'start'])->name('messages.start');
    Route::post('messages/{conversation}/accept', [MessageController::class, 'accept'])->name('messages.accept');
    Route::post('messages/{conversation}/call', [CallController::class, 'start'])->middleware('throttle:20,1')->name('calls.start');
    Route::get('calls/ringing', [CallController::class, 'ringing'])->middleware('fetch.only')->name('calls.ringing');
    Route::get('calls/{call}', [CallController::class, 'show'])->middleware('throttle:300,1')->middleware('fetch.only')->name('calls.show');
    Route::post('calls/{call}/signal', [CallController::class, 'signal'])->middleware('throttle:300,1')->name('calls.signal');
    Route::post('calls/{call}/accept', [CallController::class, 'accept'])->name('calls.accept');
    // Also from the "Decline" button on the call's notification, sent by the service worker, which has no session token.
    Route::post('calls/{call}/decline', [CallController::class, 'decline'])
        ->withoutMiddleware(ValidateCsrfToken::class)->name('calls.decline');
    Route::post('calls/{call}/end', [CallController::class, 'end'])->name('calls.end');
    Route::post('messages/{conversation}/decline', [MessageController::class, 'decline'])->name('messages.decline');
    Route::post('people/{user}/message-block', [BlockController::class, 'blockMessages'])->name('blocks.messages.store');
    Route::delete('people/{user}/message-block', [BlockController::class, 'unblockMessages'])->name('blocks.messages.destroy');
    Route::put('settings/messages', [BlockController::class, 'messagesFrom'])->name('settings.messages');

    Route::get('albums/{album}', [AlbumController::class, 'show'])->name('albums.show');
    Route::post('albums', [AlbumController::class, 'store'])->name('albums.store');
    Route::patch('albums/{album}', [AlbumController::class, 'update'])->name('albums.update');
    Route::delete('albums/{album}', [AlbumController::class, 'destroy'])->name('albums.destroy');
    Route::post('albums/{album}/photos', [AlbumController::class, 'upload'])->name('albums.upload');
    Route::patch('photos/{photo}', [AlbumController::class, 'updatePhoto'])->name('photos.update');
    Route::delete('photos/{photo}', [AlbumController::class, 'destroyPhoto'])->name('photos.destroy');
    Route::post('photos/{photo}/like', [LikeController::class, 'photo'])->name('photos.like');

    Route::get('videos', [VideoController::class, 'index'])->name('videos.index');
    Route::post('videos', [VideoController::class, 'store'])->name('videos.store');
    Route::patch('videos/{video}', [VideoController::class, 'update'])->name('videos.update');
    Route::delete('videos/{video}', [VideoController::class, 'destroy'])->name('videos.destroy');
    Route::post('videos/{video}/like', [LikeController::class, 'video'])->name('videos.like');

    Route::get('clips', [ClipController::class, 'index'])->name('clips.index');
    Route::get('clips/more', [ClipController::class, 'more'])->middleware('fetch.only')->name('clips.more');
    Route::get('clips/{post}', [ClipController::class, 'index'])->whereNumber('post')->name('clips.show');
    Route::post('clips/{post}/view', [ClipController::class, 'view'])->middleware('throttle:120,1')->name('clips.view');

    Route::get('moments/archive', [MomentController::class, 'archive'])->name('moments.archive');
    Route::get('moments/people/{user}', [MomentController::class, 'show'])->middleware('fetch.only')->name('moments.user');
    Route::post('moments', [MomentController::class, 'store'])->middleware('throttle:30,60')->name('moments.store');
    Route::post('moments/{moment}/view', [MomentController::class, 'view'])->middleware('throttle:300,1')->name('moments.view');
    Route::get('moments/{moment}/viewers', [MomentController::class, 'viewers'])->middleware('fetch.only')->name('moments.viewers');
    Route::post('moments/{moment}/reply', [MomentController::class, 'reply'])->middleware('throttle:30,1')->name('moments.reply');
    Route::post('moments/{moment}/repost', [MomentController::class, 'repost'])->middleware('throttle:30,60')->name('moments.repost');
    Route::delete('moments/{moment}', [MomentController::class, 'destroy'])->name('moments.destroy');

    Route::get('events', [EventController::class, 'index'])->name('events.index');
    Route::post('events', [EventController::class, 'store'])->name('events.store');
    Route::post('events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::delete('events/{event}', [EventController::class, 'destroy'])->name('events.destroy');
    Route::post('events/{event}/respond', [EventController::class, 'respond'])->name('events.respond');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/latest', [NotificationController::class, 'latest'])->middleware('fetch.only')->name('notifications.latest');
    Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');
    Route::get('notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');

    Route::patch('posts/{post}/audience', [PostController::class, 'audience'])->name('posts.audience');
    Route::post('posts/{post}/like', [LikeController::class, 'toggle'])->name('posts.like');
});

Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('index');
    Route::post('mail/test', [Admin\MailController::class, 'test'])->name('mail.test');
    Route::put('social-login/{provider}', [Admin\SocialLoginController::class, 'update'])->name('social-login.update');
    Route::get('users', [Admin\UserController::class, 'index'])->name('users.index');
    Route::post('users/verify', [Admin\UserController::class, 'verify'])->name('users.verify');
    Route::delete('users', [Admin\UserController::class, 'destroy'])->name('users.destroy');
    Route::delete('banned-emails/{id}', [Admin\UserController::class, 'unban'])->whereNumber('id')->name('users.unban');
    Route::patch('users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
    Route::put('users/{user}/badges', [Admin\UserController::class, 'badge'])->name('users.badge');
    Route::get('badges', [Admin\BadgeController::class, 'index'])->name('badges.index');
    Route::put('badges', [Admin\BadgeController::class, 'update'])->name('badges.update');
    Route::post('users/{user}/purge', [Admin\UserController::class, 'purge'])->name('users.purge');
    Route::get('logins', [Admin\LoginController::class, 'index'])->name('logins.index');
    Route::get('posts', [Admin\PostController::class, 'index'])->name('posts.index');
    Route::delete('posts', [Admin\PostController::class, 'destroy'])->name('posts.destroy');
    Route::get('moderation', [Admin\ModerationController::class, 'index'])->name('moderation.index');
    Route::delete('moderation', [Admin\ModerationController::class, 'destroy'])->name('moderation.destroy');
    Route::post('moderation/keep', [Admin\ModerationController::class, 'keep'])->name('moderation.keep');
    Route::put('moderation/words', [Admin\ModerationController::class, 'words'])->name('moderation.words');
    Route::get('reports', [Admin\ReportController::class, 'index'])->name('reports.index');
    Route::patch('reports/{report}', [Admin\ReportController::class, 'update'])->name('reports.update');
    Route::get('groups', [Admin\GroupController::class, 'index'])->name('groups.index');
    Route::post('groups/prune-stale', [Admin\GroupController::class, 'pruneStale'])->name('groups.prune-stale');
    Route::patch('groups/{group:id}', [Admin\GroupController::class, 'update'])->name('groups.update');
    Route::delete('groups/{group:id}', [Admin\GroupController::class, 'destroy'])->name('groups.destroy');
    Route::get('translators', [Admin\TranslatorController::class, 'index'])->name('translators.index');
    Route::put('translators', [Admin\TranslatorController::class, 'update'])->name('translators.update');
    Route::put('translators/{translator}/keys', [Admin\TranslatorController::class, 'keys'])->name('translators.keys');
    Route::post('translators/{translator}/check', [Admin\TranslatorController::class, 'check'])->name('translators.check');
    Route::get('languages', [Admin\LanguageController::class, 'index'])->name('languages.index');
    Route::post('languages', [Admin\LanguageController::class, 'store'])->name('languages.store');
    Route::put('languages/order', [Admin\LanguageController::class, 'order'])->name('languages.order');
    Route::patch('languages/{language}', [Admin\LanguageController::class, 'update'])->name('languages.update');
    Route::get('languages/{language}/texts', [Admin\LanguageController::class, 'texts'])->name('languages.texts');
    Route::put('languages/{language}/texts', [Admin\LanguageController::class, 'correct'])->name('languages.correct');
    Route::post('languages/{language}/retranslate', [Admin\LanguageController::class, 'retranslate'])->name('languages.retranslate');
    Route::post('languages/{language}/invite-image', [Admin\LanguageController::class, 'inviteImage'])->name('languages.invite-image');
    Route::post('languages/{language}/refill', [Admin\LanguageController::class, 'refill'])->name('languages.refill');
    Route::delete('languages/{language}', [Admin\LanguageController::class, 'destroy'])->name('languages.destroy');
    Route::get('pages', [Admin\PageController::class, 'index'])->name('pages.index');
    Route::post('pages', [Admin\PageController::class, 'store'])->name('pages.store');
    Route::put('pages/{page}', [Admin\PageController::class, 'update'])->name('pages.update');
    Route::delete('pages/{page}', [Admin\PageController::class, 'destroy'])->name('pages.destroy');
    Route::post('pages/{page}/translate', [Admin\PageController::class, 'translate'])->name('pages.translate');
    Route::patch('site-settings', [Admin\PageController::class, 'settings'])->name('settings.update');
    Route::patch('skins', [Admin\PageController::class, 'skins'])->name('skins.update');
    Route::get('feeds', [Admin\FeedController::class, 'index'])->name('feeds.index');
    Route::patch('feeds/pause', [Admin\FeedController::class, 'pause'])->name('feeds.pause');
    Route::patch('feeds/authors/{channel}', [Admin\FeedController::class, 'updateChannel'])->name('feeds.authors.update');
    Route::post('feeds/authors/{channel}/friends/{user}', [Admin\FeedController::class, 'answerFriend'])->name('feeds.authors.friend');
    Route::post('feeds/authors/{channel}/invitations/{invitation}', [Admin\FeedController::class, 'answerInvitation'])->name('feeds.authors.invitation');
    Route::post('feeds/sources', [Admin\FeedController::class, 'storeSource'])->name('feeds.sources.store');
    Route::patch('feeds/sources/{source}', [Admin\FeedController::class, 'updateSource'])->name('feeds.sources.update');
    Route::delete('feeds/sources/{source}', [Admin\FeedController::class, 'destroySource'])->name('feeds.sources.destroy');
    Route::post('feeds/sources/{source}/fetch', [Admin\FeedController::class, 'fetchSource'])->name('feeds.sources.fetch');
    Route::post('feeds/items/status', [Admin\FeedController::class, 'status'])->name('feeds.items.status');
    Route::post('feeds/items', [Admin\FeedController::class, 'storeItems'])->name('feeds.items.store');
    Route::post('feeds/items/{item}/publish', [Admin\FeedController::class, 'publishNow'])->name('feeds.items.publish');
    Route::get('contact', [Admin\ContactController::class, 'index'])->name('contact.index');
    Route::patch('contact/{message}', [Admin\ContactController::class, 'update'])->name('contact.update');
    Route::delete('contact/{message}', [Admin\ContactController::class, 'destroy'])->name('contact.destroy');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Any other address: the old Joomla site's ones lead to the same content here, the rest is "not found".
Route::fallback([SeoController::class, 'legacy']);
