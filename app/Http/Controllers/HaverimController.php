<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Http\Controllers;

use App\Http\Resources\PostResource;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Group;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use App\Translation\ContentTranslator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Haverim mode (App\Support\UiModes): the groups a member is in and their private chats in one list,
 * newest first, each with its unread count; the open group or chat beside it. Posts, messages, sending
 * and translation are the ones the rest of the site uses (FeedController, MessageController).
 */
class HaverimController extends Controller
{
    /** Groups in the list: the ones with the newest posts first. */
    private const GROUPS = 100;

    public function index(Request $request): Response
    {
        return Inertia::render('haverim/index', [
            'items' => fn () => $this->items($request->user()),
            'group' => null,
            'chat' => null,
            // Only when the pen is pressed: friends to start a chat with, those online first.
            'friends' => Inertia::optional(fn () => $this->friends($request->user())),
        ]);
    }

    public function group(Request $request, Group $group): Response
    {
        $user = $request->user();
        abort_if(! $group->published && ! $user->is_admin, 404);
        $role = $group->roleOf($user);
        $pivot = DB::table('group_user')->where('group_id', $group->id)->where('user_id', $user->id)->first();
        abort_if($group->is_private && ! $role && ! $user->is_admin, 403);

        // Opening the group reads it.
        if ($pivot) {
            DB::table('group_user')->where('group_id', $group->id)->where('user_id', $user->id)->update(['last_read_at' => now()]);
        }

        return Inertia::render('haverim/index', [
            'items' => fn () => $this->items($user),
            'chat' => null,
            'group' => fn () => [
                'id' => $group->id,
                'name' => $group->name,
                'slug' => $group->slug,
                'avatar' => $group->avatar_path ? asset('storage/'.$group->avatar_path) : null,
                'cover' => $group->cover_path ? asset('storage/'.$group->cover_path) : null,
                'description' => mb_strimwidth(trim(html_entity_decode(strip_tags((string) $group->description))), 0, 400, '…'),
                'is_private' => $group->is_private,
                'is_member' => (bool) $pivot,
                'approved' => (bool) ($pivot?->approved ?? false),
                'role' => $role,
                'muted' => (bool) ($pivot?->muted ?? false),
                'blocked' => $user->blockedGroupIds()->contains($group->id),
                'languages' => $this->languages($group),
                'event' => $this->nextEvent($group),
            ],
            // Only on opening: the list's refreshes leave the posts as they are.
            'posts' => fn () => PostResource::collection(FeedController::postQuery($request)->where('group_id', $group->id)
                ->when($group->is_private && ! $user->is_admin && ! $role, fn ($q) => $q->whereRaw('1 = 0'))
                ->pinnedFirst('group')
                ->simplePaginate(15)),
        ]);
    }

    public function chat(Request $request, Conversation $conversation, ContentTranslator $translator, MessageController $messages): Response
    {
        $user = $request->user();
        $chat = $messages->chat($request, $conversation, $translator);
        $other = $conversation->users()->whereKeyNot($user->id)->first();

        return Inertia::render('haverim/index', [
            'items' => fn () => $this->items($user),
            'group' => null,
            'chat' => [
                ...$chat,
                // The language each side writes in, for the line "Dana writes in Hebrew, you read in Russian".
                'languages' => [
                    'theirs' => $this->writesIn($conversation, $other),
                    'mine' => app()->getLocale(),
                ],
            ],
        ]);
    }

    /** A group's sound on or off in the list: a muted group's count turns grey and is left out of the badge. */
    public function mute(Request $request, Group $group): RedirectResponse
    {
        $muted = $request->boolean('muted');
        DB::table('group_user')->where('group_id', $group->id)->where('user_id', $request->user()->id)->update(['muted' => $muted]);

        return back();
    }

    /** "Mark everything as read": the chats and the groups. */
    public function readAll(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->conversations()->newPivotQuery()->update(['last_read_at' => now()]);
        DB::table('group_user')->where('user_id', $user->id)->update(['last_read_at' => now()]);

        return back();
    }

    /** @return list<array<string, mixed>> chats and groups together, the newest first */
    private function items(User $user): array
    {
        $locale = app()->getLocale();

        $chats = collect(app(MessageController::class)->conversations($user))->where('request', false);
        $unread = $this->unreadMessages($user, $chats->pluck('id'));
        // Each chat's last line in the reader's language when it is translated, with its own language for the little flag.
        $lastLines = $chats->isEmpty() ? collect() : Message::query()
            ->whereIn('id', Message::query()->whereIn('conversation_id', $chats->pluck('id'))->selectRaw('max(id)')->groupBy('conversation_id'))
            ->with(['contentTranslations' => fn ($q) => $q->where('locale', $locale)->where('field', 'body')])
            ->get(['id', 'conversation_id', 'user_id', 'body', 'locale'])
            ->keyBy('conversation_id');
        $items = $chats->map(fn (array $c) => [
            'key' => 'c'.$c['id'],
            'type' => 'chat',
            'id' => $c['id'],
            'name' => $c['with']['name'],
            'avatar' => $c['with']['avatar'],
            'online' => $c['with']['online'],
            'person' => $c['with'],
            'last' => $c['last'] ? (function () use ($c, $lastLines, $locale) {
                $line = $lastLines[$c['id']] ?? null;
                $translated = $line && ! $c['last']['mine'] ? $line->cachedTranslation('body', $locale) : null;

                return [
                    'body' => $translated !== null ? mb_strimwidth(trim(html_entity_decode(strip_tags($translated))), 0, 80, '…') : $c['last']['body'],
                    'mine' => $c['last']['mine'],
                    'author' => null,
                    'locale' => $translated !== null ? $line->locale : null,
                ];
            })() : null,
            'at' => $c['last']['created_at'] ?? null,
            'unread' => $unread[$c['id']] ?? 0,
            'muted' => false,
        ]);

        $memberships = DB::table('group_user')
            ->join('groups', 'groups.id', '=', 'group_user.group_id')
            ->where('group_user.user_id', $user->id)
            ->where('group_user.approved', true)
            ->where('groups.published', true)
            ->whereNotIn('groups.id', $user->blockedGroupIds())
            ->get(['groups.id', 'groups.name', 'groups.slug', 'groups.avatar_path', 'group_user.last_read_at', 'group_user.muted', 'group_user.created_at as joined_at']);

        if ($memberships->isNotEmpty()) {
            $hidden = $user->hiddenUserIds();
            $visible = fn () => Post::query()
                ->whereIn('posts.group_id', $memberships->pluck('id'))
                ->where('posts.audience', 'public')
                ->when($hidden->isNotEmpty(), fn ($q) => $q->where(fn ($q) => $q->whereNull('posts.user_id')->orWhereNotIn('posts.user_id', $hidden)));

            $latest = Post::query()
                ->whereIn('id', $visible()->selectRaw('max(posts.id)')->groupBy('posts.group_id'))
                ->with(['user:id,name', 'contentTranslations' => fn ($q) => $q->where('locale', $locale)->where('field', 'body')])
                ->get(['id', 'group_id', 'user_id', 'title', 'body', 'locale', 'created_at'])
                ->keyBy('group_id');

            // Posts by others since the member last opened the group (or joined it).
            $counts = $visible()
                ->join('group_user as gu', fn ($j) => $j->on('gu.group_id', '=', 'posts.group_id')->where('gu.user_id', $user->id))
                ->where(fn ($q) => $q->whereNull('posts.user_id')->orWhere('posts.user_id', '!=', $user->id))
                ->whereRaw('posts.created_at > coalesce(gu.last_read_at, gu.created_at)')
                ->groupBy('posts.group_id')
                ->selectRaw('posts.group_id, count(*) as n')
                ->pluck('n', 'group_id');

            $groups = $memberships
                ->sortByDesc(fn ($g) => $latest[$g->id]?->created_at?->timestamp ?? 0)
                ->take(self::GROUPS)
                ->map(function ($g) use ($latest, $counts, $locale) {
                    /** @var Post|null $post */
                    $post = $latest[$g->id] ?? null;
                    $text = $post ? ($post->cachedTranslation('body', $locale) ?? $post->body) : '';
                    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text))));
                    if ($text === '' && $post) {
                        $text = trim((string) $post->title) ?: '📷';
                    }

                    return [
                        'key' => 'g'.$g->id,
                        'type' => 'group',
                        'id' => $g->id,
                        'slug' => $g->slug,
                        'name' => $g->name,
                        'avatar' => $g->avatar_path ? asset('storage/'.$g->avatar_path) : null,
                        'online' => false,
                        'person' => null,
                        'last' => $post ? [
                            'body' => mb_strimwidth($text, 0, 90, '…'),
                            'mine' => false,
                            'author' => $post->user ? strtok($post->user->name, ' ') : null,
                            'locale' => $post->locale !== $locale && $post->cachedTranslation('body', $locale) !== null ? $post->locale : null,
                        ] : null,
                        'at' => $post?->created_at?->toIso8601String() ?? ($g->joined_at ? date(DATE_ATOM, strtotime($g->joined_at)) : null),
                        'unread' => (int) ($counts[$g->id] ?? 0),
                        'muted' => (bool) $g->muted,
                    ];
                });
            $items = $items->concat($groups);
        }

        return $items->sortByDesc(fn ($i) => $i['at'] ? strtotime($i['at']) : 0)->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function friends(User $user): array
    {
        return $user->friends()->where('blocked', false)
            ->whereNotIn('id', $user->hiddenUserIds())
            ->onlineFirst()->orderBy('name')->limit(300)->get()
            ->map(fn (User $u) => PeopleController::card($u))->all();
    }

    /** @return Collection<int, int> unread messages from the others, per chat */
    private function unreadMessages(User $user, Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        return DB::table('messages')
            ->join('conversation_user as cu', fn ($j) => $j->on('cu.conversation_id', '=', 'messages.conversation_id')->where('cu.user_id', $user->id))
            ->whereIn('messages.conversation_id', $ids)
            ->where('messages.user_id', '!=', $user->id)
            ->where(fn ($q) => $q->whereNull('cu.last_read_at')->orWhereColumn('messages.created_at', '>', 'cu.last_read_at'))
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as n')
            ->pluck('n', 'conversation_id')
            ->map(fn ($n) => (int) $n);
    }

    /** @return list<array{code: string, share: int}> the languages the group's recent posts are written in */
    private function languages(Group $group): array
    {
        $rows = Post::query()->where('group_id', $group->id)->whereNotNull('locale')
            ->latest('id')->limit(300)->pluck('locale');
        $total = $rows->count();
        if ($total === 0) {
            return [];
        }

        return $rows->countBy()->sortDesc()->take(4)
            ->map(fn ($n, $code) => ['code' => (string) $code, 'share' => (int) round($n * 100 / $total)])
            ->filter(fn ($l) => $l['share'] > 0)->values()->all();
    }

    private function nextEvent(Group $group): ?array
    {
        $event = Event::query()->where('group_id', $group->id)->where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at')->first();

        return $event ? [
            'id' => $event->id,
            'title' => $event->localized('title') ?? $event->title,
            'starts_at' => $event->starts_at?->toIso8601String(),
            'location' => $event->location,
        ] : null;
    }

    /** The language the other side writes in: what their recent messages here were written in, else their profile's. */
    private function writesIn(Conversation $conversation, ?User $other): ?string
    {
        if (! $other) {
            return null;
        }
        $recent = $conversation->messages()->where('user_id', $other->id)->whereNotNull('locale')->latest('id')->limit(10)->pluck('locale');

        return $recent->countBy()->sortDesc()->keys()->first() ?? $other->locale;
    }
}
