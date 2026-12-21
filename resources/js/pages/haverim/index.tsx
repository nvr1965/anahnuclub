/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { type Message } from '@/components/chat-bubble';
import { Chat, type ChatConversation } from '@/components/chat-panel';
import { GroupInvite } from '@/components/group-invite';
import { PanelMenu, panelMenuItem } from '@/components/notification-bell';
import { PostComposer } from '@/components/post-composer';
import { PostList } from '@/components/post-list';
import { PushPrompt } from '@/components/push-prompt';
import { ShareMenu } from '@/components/share-menu';
import { UserAvatar } from '@/components/user-avatar';
import ClubLayout from '@/layouts/club-layout';
import { flagUrl } from '@/lib/flags';
import { useT } from '@/lib/i18n';
import { onFreshNews } from '@/lib/push';
import { type Paginated, type Person, type Post, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Bell,
    BellOff,
    CalendarDays,
    Check,
    ExternalLink,
    Languages,
    MessagesSquare,
    Search,
    SquarePen,
    UserPlus,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

interface Item {
    key: string;
    type: 'chat' | 'group';
    id: number;
    slug?: string;
    name: string;
    avatar: string | null;
    online: boolean;
    person: Person | null;
    last: { body: string; mine: boolean; author: string | null; locale: string | null } | null;
    at: string | null;
    unread: number;
    muted: boolean;
}

interface OpenGroup {
    id: number;
    name: string;
    slug: string;
    avatar: string | null;
    cover: string | null;
    description: string;
    is_private: boolean;
    is_member: boolean;
    approved: boolean;
    role: string | null;
    muted: boolean;
    blocked: boolean;
    languages: { code: string; share: number }[];
    event: { id: number; title: string; starts_at: string | null; location: string | null } | null;
}

interface Props {
    items: Item[];
    group: OpenGroup | null;
    posts?: Paginated<Post>;
    chat: { conversation: ChatConversation; messages: Message[]; languages: { theirs: string | null; mine: string } } | null;
    /** Asked for only when the pen is pressed. */
    friends?: Person[];
}

/** How often the list (and an open chat) asks for news: there is no live connection on shared hosting. */
const POLL_MS = 4000;

/** Colours for groups without a picture, picked by the group's number. */
const TINTS = [
    'from-orange-500 to-rose-600',
    'from-emerald-500 to-teal-600',
    'from-blue-500 to-indigo-600',
    'from-purple-500 to-pink-500',
    'from-sky-500 to-brand',
    'from-amber-400 to-orange-500',
    'from-teal-400 to-blue-500',
];

const initials = (name: string) =>
    name
        .replace(/[«»"“”„(),.:!?—–-]/g, ' ')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toLocaleUpperCase();

/**
 * When the last line came, as a messenger shows it: the time today, the weekday this week, else the date
 * (with the year when it is not this year). Never "1 m", which reads as a minute and as a month alike.
 */
function listTime(iso: string, locale: string, now = new Date()): string {
    const at = new Date(iso);
    if (Number.isNaN(at.getTime())) return '';
    const day = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    const days = Math.round((day(now) - day(at)) / 86400000);
    if (days <= 0) return at.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' });
    if (days < 7) return at.toLocaleDateString(locale, { weekday: 'short' });
    return at.toLocaleDateString(locale, { day: 'numeric', month: 'short', ...(at.getFullYear() !== now.getFullYear() ? { year: 'numeric' } : {}) });
}

/** A group's picture: square with round corners, so groups stand apart from people (round) in the list. */
function GroupAvatar({ group, className = 'size-13' }: { group: { id: number; name: string; avatar: string | null }; className?: string }) {
    if (group.avatar) return <img src={group.avatar} alt="" loading="lazy" className={`shrink-0 rounded-2xl object-cover ${className}`} />;

    return (
        <span
            aria-hidden
            className={`flex shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br font-semibold text-white ${TINTS[group.id % TINTS.length]} ${className}`}
        >
            {initials(group.name)}
        </span>
    );
}

function Flag({ code, className = 'h-3 w-4' }: { code: string | null; className?: string }) {
    const url = code ? flagUrl(code) : null;
    if (!url) return null;

    return (
        <img
            src={url}
            alt={code ?? ''}
            className={`inline-block shrink-0 rounded-[2px] object-cover shadow-[0_0_0_1px_rgba(0,0,0,0.08)] ${className}`}
        />
    );
}

function Count({ n, muted }: { n: number; muted: boolean }) {
    if (n <= 0) return null;

    return (
        <span
            className={`flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[0.75rem] font-semibold text-white ${muted ? 'bg-slate-300 dark:bg-neutral-600' : 'from-header-from to-header-to bg-gradient-to-br'}`}
        >
            {n > 99 ? '99+' : n}
        </span>
    );
}

export default function Haverim({ items, group, posts, chat, friends }: Props) {
    const t = useT();
    const { locale } = usePage<SharedData>().props;
    const [filter, setFilter] = useState<'all' | 'people' | 'groups' | 'unread'>('all');
    const [query, setQuery] = useState('');
    // The pen: pick a friend to write to, without leaving the messenger.
    const [composing, setComposing] = useState(false);
    const compose = () => {
        setComposing(!composing);
        setQuery('');
        if (!composing && !friends) router.reload({ only: ['friends'] });
    };
    const needle = query.trim().toLocaleLowerCase();
    const people = (friends ?? []).filter((f) => !needle || f.name.toLocaleLowerCase().includes(needle));
    const open = group ? `g${group.id}` : chat ? `c${chat.conversation.id}` : null;

    const rows = useMemo(
        () =>
            items
                .filter(
                    (i) => filter === 'all' || (filter === 'people' ? i.type === 'chat' : filter === 'groups' ? i.type === 'group' : i.unread > 0),
                )
                .filter((i) => !needle || i.name.toLocaleLowerCase().includes(needle) || i.last?.body.toLocaleLowerCase().includes(needle)),
        [items, filter, needle],
    );

    useEffect(() => {
        // New messages and posts come in without reloading: the list always, the open chat too. An open group keeps its posts as they are.
        const only = chat ? ['items', 'chat', 'counts'] : ['items', 'counts'];
        const refresh = () => router.reload({ only });
        const timer = setInterval(
            () => {
                if (document.visibilityState === 'visible') refresh();
            },
            chat ? POLL_MS : POLL_MS * 3,
        );
        const stop = onFreshNews(refresh);
        return () => {
            clearInterval(timer);
            stop();
        };
    }, [open]); // eslint-disable-line react-hooks/exhaustive-deps

    const title = group?.name ?? chat?.conversation.with.name ?? 'Haverim';

    return (
        <ClubLayout full>
            <Head title={title} />
            <div className="bg-page h-full md:p-3">
                <div
                    className={`grid h-full grid-cols-1 gap-3 md:grid-cols-[360px_minmax(0,1fr)] ${group ? 'xl:grid-cols-[340px_minmax(0,1fr)_280px]' : ''}`}
                >
                    <aside
                        className={`min-h-0 min-w-0 flex-col overflow-hidden bg-white md:rounded-xl md:shadow-sm dark:bg-neutral-900 ${open ? 'hidden md:flex' : 'flex'}`}
                    >
                        <div className="flex items-center gap-2 px-4 pt-4 pb-2">
                            <h1 className="flex-1 text-2xl font-bold">{composing ? t('New message') : t('Chats')}</h1>
                            <PanelMenu>
                                {(hide) => (
                                    <>
                                        <button
                                            type="button"
                                            className={panelMenuItem}
                                            onClick={() => {
                                                hide();
                                                router.post(route('haverim.read'), {}, { preserveScroll: true });
                                            }}
                                        >
                                            <Check />
                                            {t('Mark everything as read')}
                                        </button>
                                        <Link href={route('groups.index')} className={panelMenuItem}>
                                            <MessagesSquare />
                                            {t('Find groups')}
                                        </Link>
                                    </>
                                )}
                            </PanelMenu>
                            <button
                                type="button"
                                onClick={compose}
                                aria-label={composing ? t('Close') : t('New message')}
                                title={composing ? t('Close') : t('New message')}
                                className="flex size-9 items-center justify-center rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            >
                                {composing ? <X className="size-5" /> : <SquarePen className="size-5" />}
                            </button>
                        </div>
                        <label className="mx-4 mb-3 flex items-center gap-2 rounded-full bg-slate-100 px-3 py-2 dark:bg-neutral-800">
                            <Search className="text-muted-foreground size-4 shrink-0" />
                            <input
                                type="search"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder={composing ? t('Search friends') : t('Search chats and groups')}
                                className="min-w-0 flex-1 bg-transparent text-[0.9375rem] outline-none"
                            />
                            {query && (
                                <button type="button" onClick={() => setQuery('')} aria-label={t('Clear')} className="text-muted-foreground">
                                    <X className="size-4" />
                                </button>
                            )}
                        </label>
                        {!composing && <PushPrompt />}
                        <div className={`flex gap-1.5 overflow-x-auto px-3 pb-2 ${composing ? 'hidden' : ''}`}>
                            {(
                                [
                                    ['all', t('All')],
                                    ['people', t('People')],
                                    ['groups', t('Groups')],
                                    ['unread', t('Unread')],
                                ] as const
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={filter === key}
                                    onClick={() => setFilter(key)}
                                    className="shrink-0 rounded-full bg-slate-100 px-3 py-1.5 text-sm font-medium whitespace-nowrap hover:bg-slate-200 aria-pressed:bg-slate-900 aria-pressed:text-white dark:bg-neutral-800 dark:aria-pressed:bg-white dark:aria-pressed:text-black"
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                        <div className="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
                            {composing && (
                                <>
                                    {friends && people.length === 0 && (
                                        <p className="text-muted-foreground px-3 py-10 text-center text-[0.9375rem]">
                                            {needle ? t('Nothing found.') : t('No friends yet.')}
                                        </p>
                                    )}
                                    {people.map((friend) => (
                                        <button
                                            key={friend.id}
                                            type="button"
                                            onClick={() => router.post(route('messages.start', friend.id))}
                                            className="flex w-full items-center gap-3 rounded-xl p-2 text-start hover:bg-slate-100 dark:hover:bg-neutral-800"
                                        >
                                            <UserAvatar person={friend} className="size-11" />
                                            <span dir="auto" className="min-w-0 flex-1 truncate text-[0.9375rem] font-medium">
                                                {friend.name}
                                            </span>
                                        </button>
                                    ))}
                                </>
                            )}
                            {!composing && rows.length === 0 && (
                                <p className="text-muted-foreground px-3 py-10 text-center text-[0.9375rem]">
                                    {needle
                                        ? t('Nothing found.')
                                        : filter === 'unread'
                                          ? t('Everything is read.')
                                          : t('No chats or groups yet. Join a group or write to a friend.')}
                                </p>
                            )}
                            {!composing && rows.map((item) => <Row key={item.key} item={item} active={item.key === open} locale={locale} />)}
                        </div>
                    </aside>

                    <section
                        className={`min-h-0 min-w-0 flex-col overflow-hidden bg-white md:rounded-xl md:shadow-sm dark:bg-neutral-900 ${open ? 'flex' : 'hidden md:flex'}`}
                    >
                        {group && posts ? (
                            <GroupPane group={group} posts={posts} />
                        ) : chat ? (
                            <Chat
                                key={chat.conversation.id}
                                conversation={chat.conversation}
                                messages={chat.messages}
                                backHref={route('haverim.index')}
                                banner={<Bridge name={chat.conversation.with.name} languages={chat.languages} />}
                            />
                        ) : (
                            <div className="flex flex-1 flex-col items-center justify-center gap-4 p-6 text-center">
                                <span className="from-header-from to-header-to flex size-24 items-center justify-center rounded-3xl bg-gradient-to-br text-white shadow-lg">
                                    <Languages className="size-12" />
                                </span>
                                <p className="text-[1.0625rem] font-bold">{t('Choose a chat or a group')}</p>
                                <p className="text-muted-foreground max-w-sm text-[0.9375rem]">
                                    {t('Everyone writes in their own language: messages and posts are translated for you.')}
                                </p>
                            </div>
                        )}
                    </section>

                    {group && (
                        <aside className="hidden min-h-0 space-y-3 overflow-y-auto xl:block">
                            <GroupSide group={group} />
                        </aside>
                    )}
                </div>
            </div>
        </ClubLayout>
    );
}

function Row({ item, active, locale }: { item: Item; active: boolean; locale: string }) {
    const t = useT();
    const href = item.type === 'group' ? route('haverim.group', item.slug) : route('haverim.chat', item.id);
    const bold = item.unread > 0 && !item.muted;

    return (
        <Link
            href={href}
            preserveScroll
            className={`relative flex items-center gap-3 rounded-xl p-2 hover:bg-slate-100 dark:hover:bg-neutral-800 ${active ? 'bg-brand-soft dark:bg-brand/20' : ''}`}
        >
            {active && <span className="bg-brand absolute inset-y-3 start-0 w-1 rounded-full" />}
            <span className="relative shrink-0">
                {item.type === 'group' ? (
                    <GroupAvatar group={item} />
                ) : (
                    <UserAvatar person={item.person ?? { name: item.name, avatar: item.avatar, online: item.online }} className="size-13" />
                )}
                {item.last?.locale && item.last.locale !== locale && (
                    <span className="absolute -end-1 -bottom-0.5 rounded-[3px] border-2 border-white leading-none dark:border-neutral-900">
                        <Flag code={item.last.locale} className="h-2.5 w-3.5" />
                    </span>
                )}
            </span>
            <span className="min-w-0 flex-1">
                <span className="flex items-center gap-2">
                    <span dir="auto" className={`min-w-0 flex-1 truncate text-[0.9375rem] ${bold ? 'font-bold' : 'font-semibold'}`}>
                        {item.name}
                    </span>
                    {item.at && <span className="text-muted-foreground shrink-0 text-xs">{listTime(item.at, locale)}</span>}
                </span>
                <span className="mt-0.5 flex items-center gap-2">
                    <span
                        className={`min-w-0 flex-1 truncate text-[0.8125rem] ${bold ? 'text-slate-800 dark:text-neutral-200' : 'text-muted-foreground'}`}
                    >
                        {item.last ? (
                            <>
                                {item.last.mine && `${t('You')}: `}
                                {item.last.author && (
                                    <>
                                        <bdi className="font-medium text-slate-700 dark:text-neutral-300">{item.last.author}</bdi>:{' '}
                                    </>
                                )}
                                <bdi>{item.last.body}</bdi>
                            </>
                        ) : item.type === 'group' ? (
                            t('No posts yet.')
                        ) : (
                            ''
                        )}
                    </span>
                    {item.muted && <BellOff className="size-3.5 shrink-0 text-slate-400" />}
                    <Count n={item.unread} muted={item.muted} />
                </span>
            </span>
        </Link>
    );
}

/** Over the messages: who writes in which language and who reads in which, and that it is translated both ways. */
function Bridge({ name, languages }: { name: string; languages: { theirs: string | null; mine: string } }) {
    const t = useT();
    const { languages: known } = usePage<SharedData>().props;
    const nameOf = (code: string) => known.find((l) => l.code === code)?.native_name ?? code.toUpperCase();
    if (!languages.theirs || languages.theirs === languages.mine) return null;

    return (
        <div className="flex flex-wrap items-center justify-center gap-x-2 gap-y-1 bg-gradient-to-r from-indigo-50 to-violet-50 px-4 py-2 text-[0.8125rem] font-medium text-indigo-700 dark:from-indigo-950 dark:to-violet-950 dark:text-indigo-200">
            <span className="inline-flex items-center gap-1.5">
                <Flag code={languages.theirs} />
                <bdi>{name}</bdi>
                <span>— {nameOf(languages.theirs)}</span>
            </span>
            <ArrowRight className="size-3.5 rtl:rotate-180" />
            <span className="inline-flex items-center gap-1.5">
                <Flag code={languages.mine} />
                <span>
                    {t('you')} — {nameOf(languages.mine)}
                </span>
            </span>
            <span className="opacity-80">· {t('Messages are translated both ways')}</span>
        </div>
    );
}

/**
 * An open group, as a messenger shows it: one slim line on top (no cover, no picture), the name small with its state
 * under it, and the buttons beside: recommend it to friends, sound, the group's own page. The posts scroll under it.
 */
function GroupPane({ group, posts }: { group: OpenGroup; posts: Paginated<Post> }) {
    const t = useT();
    const { name } = usePage<SharedData>().props;
    const iconButton =
        'inline-flex size-9 shrink-0 items-center justify-center gap-1.5 rounded-full text-slate-600 outline-none hover:bg-slate-100 sm:w-auto sm:px-3 sm:text-sm sm:font-semibold dark:text-neutral-300 dark:hover:bg-neutral-800';
    const recommend = t('Recommend to friends');

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <header className="flex h-14 shrink-0 items-center gap-1 border-b border-slate-200 px-2 sm:px-3 dark:border-neutral-800">
                <Link
                    href={route('haverim.index')}
                    aria-label={t('Back')}
                    className="flex size-9 shrink-0 items-center justify-center rounded-full hover:bg-slate-100 md:hidden dark:hover:bg-neutral-800"
                >
                    <ArrowLeft className="size-5 rtl:rotate-180" />
                </Link>
                <Link href={route('groups.show', group.slug)} className="min-w-0 flex-1 px-1.5">
                    <h1 dir="auto" className="truncate text-base leading-tight font-semibold">
                        {group.name}
                    </h1>
                    <p className="text-muted-foreground truncate text-xs">
                        {group.is_member
                            ? group.approved
                                ? t('You are in the group')
                                : t('Waiting for approval')
                            : group.is_private
                              ? t('Closed group')
                              : t('Open group')}
                    </p>
                </Link>
                {!group.is_member && !group.blocked && (
                    <button
                        type="button"
                        onClick={() => router.post(route('groups.join', group.slug), {}, { preserveScroll: true })}
                        className="bg-brand hover:bg-brand-dark shrink-0 rounded-full px-3.5 py-1.5 text-sm font-semibold text-white"
                    >
                        {t('Join')}
                    </button>
                )}
                {!group.blocked &&
                    (group.role ? (
                        <GroupInvite group={group} label={recommend} className={iconButton} />
                    ) : (
                        <ShareMenu
                            url={route('groups.show', group.slug)}
                            title={`${group.name} · ${name}`}
                            label={<span className="max-sm:hidden">{recommend}</span>}
                            icon={<UserPlus className="size-4" />}
                            className={iconButton}
                        />
                    ))}
                {group.is_member && (
                    <button
                        type="button"
                        aria-pressed={group.muted}
                        aria-label={group.muted ? t('Sound on') : t('Sound off')}
                        title={group.muted ? t('Sound on') : t('Sound off')}
                        className={`${iconButton} sm:w-9 sm:px-0`}
                        onClick={() => router.post(route('haverim.mute', group.slug), { muted: !group.muted }, { preserveScroll: true })}
                    >
                        {group.muted ? <BellOff className="size-4" /> : <Bell className="size-4" />}
                    </button>
                )}
                <Link
                    href={route('groups.show', group.slug)}
                    aria-label={t('Group page')}
                    title={t('Group page')}
                    className={`${iconButton} sm:w-9 sm:px-0`}
                >
                    <ExternalLink className="size-4" />
                </Link>
            </header>
            <div className="min-h-0 flex-1 space-y-4 overflow-y-auto bg-slate-50 p-3 sm:p-4 dark:bg-neutral-950">
                {group.blocked ? (
                    <p className="text-muted-foreground rounded-lg bg-white p-4 text-center text-[0.9375rem] dark:bg-neutral-900">
                        {t('You blocked this group. Its posts are hidden from you.')}
                    </p>
                ) : (
                    <>
                        {group.is_member && group.approved && <PostComposer groupId={group.id} />}
                        <PostList posts={posts} />
                    </>
                )}
            </div>
        </div>
    );
}

/** Beside an open group on wide screens (from 1280px): its languages, its next event, what it is about. No member counts (the club shows none). */
function GroupSide({ group }: { group: OpenGroup }) {
    const t = useT();
    const { locale, languages: known } = usePage<SharedData>().props;
    const nameOf = (code: string) => known.find((l) => l.code === code)?.native_name ?? code.toUpperCase();
    const colours = ['bg-brand', 'bg-header-to', 'bg-amber-500', 'bg-slate-400'];
    const box = 'rounded-xl bg-white p-4 shadow-sm dark:bg-neutral-900';

    return (
        <>
            {group.languages.length > 0 && (
                <div className={box}>
                    <h2 className="font-semibold">{t('Languages of the group')}</h2>
                    <p className="text-muted-foreground mt-1 text-[0.8125rem]">
                        {t('Posts in other languages are translated into :language for you.', { language: nameOf(locale) })}
                    </p>
                    <div className="mt-3 flex h-2 overflow-hidden rounded-full">
                        {group.languages.map((l, i) => (
                            <span key={l.code} className={colours[i]} style={{ width: `${l.share}%` }} />
                        ))}
                    </div>
                    <ul className="mt-3 space-y-1.5 text-[0.8125rem]">
                        {group.languages.map((l, i) => (
                            <li key={l.code} className="flex items-center gap-2">
                                <span className={`size-2.5 rounded-sm ${colours[i]}`} />
                                <Flag code={l.code} />
                                <span className="flex-1">{nameOf(l.code)}</span>
                                <span className="text-muted-foreground">{l.share}%</span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {group.event && (
                <Link
                    href={route('events.show', group.event.id)}
                    className={`${box} flex items-center gap-3 hover:bg-slate-50 dark:hover:bg-neutral-800`}
                >
                    <span className="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-rose-50 text-rose-600 dark:bg-rose-950">
                        {group.event.starts_at ? (
                            <>
                                <span className="text-lg leading-none font-bold">{new Date(group.event.starts_at).getDate()}</span>
                                <span className="text-[0.625rem] font-semibold uppercase">
                                    {new Date(group.event.starts_at).toLocaleDateString(locale, { month: 'short' })}
                                </span>
                            </>
                        ) : (
                            <CalendarDays className="size-5" />
                        )}
                    </span>
                    <span className="min-w-0">
                        <span className="text-muted-foreground block text-xs">{t('Next event')}</span>
                        <span dir="auto" className="block truncate text-sm font-semibold">
                            {group.event.title}
                        </span>
                        {group.event.starts_at && (
                            <span className="text-muted-foreground block text-xs">
                                {new Date(group.event.starts_at).toLocaleString(locale, { weekday: 'short', hour: '2-digit', minute: '2-digit' })}
                                {group.event.location && ` · ${group.event.location}`}
                            </span>
                        )}
                    </span>
                </Link>
            )}
            {group.description && (
                <div className={box}>
                    <h2 className="font-semibold">{t('About the group')}</h2>
                    <p dir="auto" className="text-muted-foreground mt-1 text-[0.8125rem] whitespace-pre-line">
                        {group.description}
                    </p>
                </div>
            )}
        </>
    );
}
