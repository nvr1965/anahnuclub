/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { type Message } from '@/components/chat-bubble';
import { Chat } from '@/components/chat-panel';
import { PanelMenu, panelMenuItem } from '@/components/notification-bell';
import { PushPrompt } from '@/components/push-prompt';
import { UserAvatar } from '@/components/user-avatar';
import ClubLayout from '@/layouts/club-layout';
import { useT } from '@/lib/i18n';
import { onFreshNews } from '@/lib/push';
import { shortAgo } from '@/lib/relative-time';
import { type Person, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { BellRing, Check, MessageCircle, MessageCircleQuestion, Search, SquarePen, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface ConversationRow {
    id: number;
    with: Person;
    last: { body: string; mine: boolean; created_at: string | null } | null;
    unread: boolean;
    request: boolean;
}

interface Props {
    conversations: ConversationRow[];
    /** Chats non-friends started that wait to be accepted, as on Facebook. */
    requests: ConversationRow[];
    friends: Person[];
    /** Friends for the row over the chats, those online first. */
    contacts: Person[];
    conversation: {
        id: number;
        with: Person & { last_seen_at: string | null };
        blocked: 'by_me' | 'messages_by_me' | 'by_them' | 'friends_only' | null;
        request: boolean;
        friends: boolean;
        /** The other member let this chat in and still takes messages, so they can be called. */
        can_call: boolean;
    } | null;
    messages: Message[];
}

/** How often an open chat asks for new messages (there is no live connection on shared hosting). */
const POLL_MS = 4000;

export default function Messages({ conversations, requests, friends, contacts, conversation, messages }: Props) {
    const t = useT();
    const { locale } = usePage<SharedData>().props;
    const [tab, setTab] = useState<'all' | 'unread' | 'requests'>(conversation?.request ? 'requests' : 'all');
    // The pen at the top: pick a friend to write to, as Messenger's "New message".
    const [composing, setComposing] = useState(false);
    const [query, setQuery] = useState('');
    const search = useRef<HTMLInputElement>(null);
    const needle = query.trim().toLocaleLowerCase();
    const matches = (person: Person) => !needle || person.name.toLocaleLowerCase().includes(needle);
    const rows = (tab === 'requests' ? requests : conversations)
        .filter((row) => tab !== 'unread' || row.unread)
        .filter((row) => matches(row.with) || (needle && row.last?.body.toLocaleLowerCase().includes(needle)));
    // Every friend is in the messenger: those there is no chat with yet follow the chats.
    const people = composing
        ? [...contacts, ...friends.filter((f) => !contacts.some((c) => c.id === f.id))].filter(matches)
        : tab === 'all' || needle
          ? friends.filter(matches)
          : [];
    const startChat = (person: Person) => router.post(route('messages.start', person.id));
    const unread = conversations.filter((c) => c.unread).length;

    // A request just accepted moves to the chats, and the list follows it there.
    useEffect(() => {
        if (conversation && !conversation.request && tab === 'requests') setTab('all');
    }, [conversation?.id, conversation?.request]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        // The open chat too: a friendship accepted meanwhile brings up the call buttons.
        const refresh = () => router.reload({ only: ['conversations', 'requests', 'friends', 'contacts', 'conversation', 'messages', 'counts'] });
        const timer = setInterval(
            () => {
                if (document.visibilityState === 'visible') refresh();
            },
            conversation ? POLL_MS : POLL_MS * 3,
        );
        // A push, the tab back in front or the connection back: no waiting for the next round.
        const stop = onFreshNews(refresh);
        return () => {
            clearInterval(timer);
            stop();
        };
    }, [conversation?.id]);

    const markAllRead = async () => {
        await fetch(route('messages.read'), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
            },
        });
        router.reload({ only: ['conversations', 'counts'] });
    };

    return (
        <ClubLayout full>
            <Head title={conversation ? conversation.with.name : t('Messages')} />
            {/* Messenger on Facebook: the chats down the start side, the open chat filling the rest of the screen. */}
            <div className="grid h-full grid-cols-1 md:grid-cols-[360px_minmax(0,1fr)]">
                <aside
                    className={`min-h-0 min-w-0 flex-col border-slate-200 bg-white md:border-e dark:border-neutral-800 dark:bg-neutral-900 ${conversation ? 'hidden md:flex' : 'flex'}`}
                >
                    <div className="flex items-center justify-between px-4 pt-4 pb-2">
                        <h1 className="text-2xl font-bold">{composing ? t('New message') : t('Chats')}</h1>
                        <div className="flex gap-2">
                            {!composing && (
                                <PanelMenu>
                                    {(hide) => (
                                        <>
                                            <button
                                                type="button"
                                                className={panelMenuItem}
                                                onClick={() => {
                                                    hide();
                                                    markAllRead();
                                                }}
                                            >
                                                <Check />
                                                {t('Mark all chats as read')}
                                            </button>
                                            <button
                                                type="button"
                                                className={panelMenuItem}
                                                onClick={() => {
                                                    hide();
                                                    setTab('requests');
                                                }}
                                            >
                                                <MessageCircleQuestion />
                                                {t('Message requests')}
                                            </button>
                                            <button
                                                type="button"
                                                className={panelMenuItem}
                                                onClick={() => {
                                                    hide();
                                                    window.dispatchEvent(new Event('club:push-check'));
                                                }}
                                            >
                                                <BellRing />
                                                {t('Check notifications')}
                                            </button>
                                        </>
                                    )}
                                </PanelMenu>
                            )}
                            <button
                                type="button"
                                onClick={() => {
                                    setComposing(!composing);
                                    setQuery('');
                                    search.current?.focus();
                                }}
                                aria-label={composing ? t('Close') : t('New message')}
                                title={composing ? t('Close') : t('New message')}
                                className="flex size-9 items-center justify-center rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            >
                                {composing ? <X className="size-5" /> : <SquarePen className="size-5" />}
                            </button>
                        </div>
                    </div>
                    <label className="mx-4 mb-3 flex items-center gap-2 rounded-full bg-slate-100 px-3 py-2 dark:bg-neutral-800">
                        <Search className="text-muted-foreground size-4 shrink-0" />
                        <input
                            ref={search}
                            type="search"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder={composing ? t('Search friends') : t('Search messages')}
                            className="min-w-0 flex-1 bg-transparent text-[0.9375rem] outline-none"
                        />
                        {query && (
                            <button type="button" onClick={() => setQuery('')} aria-label={t('Clear')} className="text-muted-foreground">
                                <X className="size-4" />
                            </button>
                        )}
                    </label>

                    {!composing && <PushPrompt />}

                    {!composing && (
                        <div className="flex gap-1 px-3 pb-2">
                            {(
                                [
                                    ['all', t('All'), 0],
                                    ['unread', t('Unread'), unread],
                                    ['requests', t('Requests'), requests.length],
                                ] as const
                            ).map(([key, label, count]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={tab === key}
                                    onClick={() => setTab(key)}
                                    className="aria-pressed:bg-brand-soft aria-pressed:text-brand dark:aria-pressed:bg-brand/20 rounded-full px-3 py-1.5 text-[0.9375rem] font-semibold hover:bg-slate-100 dark:hover:bg-neutral-800"
                                >
                                    {label}
                                    {count > 0 && <span className="ms-1 text-[0.8125rem] opacity-80">{count}</span>}
                                </button>
                            ))}
                        </div>
                    )}

                    <div className="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
                        {!composing && (
                            <>
                                {tab === 'requests' && (
                                    <p className="text-muted-foreground px-2 pb-2 text-[0.8125rem]">
                                        {t('Messages from people who are not your friends.')}
                                    </p>
                                )}
                                {rows.length === 0 && people.length === 0 && (
                                    <p className="text-muted-foreground px-2 py-8 text-center text-[0.9375rem]">
                                        {needle
                                            ? t('Nothing found.')
                                            : tab === 'requests'
                                              ? t('No requests.')
                                              : tab === 'unread'
                                                ? t('No unread chats.')
                                                : t('No conversations yet. Open a member’s profile and press “Message”.')}
                                    </p>
                                )}
                                {rows.map((row) => (
                                    <Link
                                        key={row.id}
                                        href={route('messages.show', row.id)}
                                        preserveScroll
                                        className={`flex items-center gap-3 rounded-lg p-2 hover:bg-slate-100 dark:hover:bg-neutral-800 ${conversation?.id === row.id ? 'bg-slate-100 dark:bg-neutral-800' : ''}`}
                                    >
                                        <UserAvatar person={row.with} className="size-14" />
                                        <span className="min-w-0 flex-1">
                                            <span
                                                dir="auto"
                                                className={`block truncate text-[0.9375rem] ${row.unread ? 'font-bold' : 'font-medium'}`}
                                            >
                                                {row.with.name}
                                            </span>
                                            <span
                                                className={`flex min-w-0 gap-1 text-[0.8125rem] ${row.unread ? 'font-semibold text-slate-900 dark:text-white' : 'text-muted-foreground'}`}
                                            >
                                                <span dir="auto" className="min-w-0 truncate">
                                                    {row.last && (
                                                        <>
                                                            {row.last.mine && `${t('You')}: `}
                                                            {row.last.body}
                                                        </>
                                                    )}
                                                </span>
                                                {row.last?.created_at && <span className="shrink-0">· {shortAgo(row.last.created_at, locale)}</span>}
                                            </span>
                                        </span>
                                        {row.unread && <span className="bg-brand size-3 shrink-0 rounded-full" />}
                                    </Link>
                                ))}
                            </>
                        )}
                        {people.length > 0 && (
                            <>
                                {!composing && (
                                    <h2 className="text-muted-foreground px-2 pt-3 pb-1 text-[0.8125rem] font-semibold">{t('Friends')}</h2>
                                )}
                                {people.map((friend) => (
                                    <button
                                        key={friend.id}
                                        type="button"
                                        onClick={() => startChat(friend)}
                                        className="flex w-full items-center gap-3 rounded-lg p-2 text-start hover:bg-slate-100 dark:hover:bg-neutral-800"
                                    >
                                        <UserAvatar person={friend} className={composing ? 'size-11' : 'size-14'} />
                                        <span dir="auto" className="min-w-0 flex-1 truncate text-[0.9375rem] font-medium">
                                            {friend.name}
                                        </span>
                                    </button>
                                ))}
                            </>
                        )}
                        {composing && people.length === 0 && (
                            <p className="text-muted-foreground px-2 py-8 text-center text-[0.9375rem]">
                                {needle ? t('Nothing found.') : t('No friends yet.')}
                            </p>
                        )}
                    </div>
                </aside>

                <div className={`bg-page min-h-0 min-w-0 p-0 md:p-3 ${conversation ? 'flex' : 'hidden md:flex'}`}>
                    <div className="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden bg-white md:rounded-lg md:shadow-sm dark:bg-neutral-900">
                        {conversation ? (
                            <Chat key={conversation.id} conversation={conversation} messages={messages} />
                        ) : (
                            <div className="flex flex-1 flex-col items-center justify-center gap-4">
                                <span className="from-brand-soft flex size-24 items-center justify-center rounded-full bg-gradient-to-br to-white shadow-inner dark:from-neutral-800 dark:to-neutral-900">
                                    <MessageCircle className="text-brand size-12" />
                                </span>
                                <p className="text-[1.0625rem] font-bold">{t('No chat selected')}</p>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </ClubLayout>
    );
}
