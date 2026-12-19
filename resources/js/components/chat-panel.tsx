/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { Bubble, fileSize, gap, type Message } from '@/components/chat-bubble';
import { EMOJI } from '@/components/chat-dock';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { UserAvatar } from '@/components/user-avatar';
import { startCall } from '@/components/video-call';
import { useAutoTranslate } from '@/hooks/use-auto-translate';
import { useKeyboardViewport } from '@/hooks/use-keyboard-viewport';
import { useT } from '@/lib/i18n';
import { relativeTime } from '@/lib/relative-time';
import { type Person, type SharedData } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Ban,
    Check,
    Ellipsis,
    FileText,
    ImagePlus,
    MessageCircleOff,
    Paperclip,
    Phone,
    SendHorizontal,
    Smile,
    ThumbsUp,
    Trash2,
    Video,
    X,
} from 'lucide-react';
import { type FormEventHandler, type KeyboardEvent, type ReactNode, useEffect, useRef, useState } from 'react';

const barButton =
    'text-brand flex size-10 shrink-0 items-center justify-center rounded-full hover:bg-slate-100 disabled:opacity-40 dark:hover:bg-neutral-800 [&>svg]:size-6';

export type ChatConversation = {
    id: number;
    with: Person & { last_seen_at: string | null };
    blocked: 'by_me' | 'messages_by_me' | 'by_them' | 'friends_only' | null;
    request: boolean;
    friends: boolean;
    /** The other member let this chat in and still takes messages, so they can be called. */
    can_call: boolean;
};

/** One open chat. The Haverim page (pages/haverim) shows it too, with its own way back and a line over the messages. */
export function Chat({
    conversation,
    messages,
    backHref,
    banner,
}: {
    conversation: ChatConversation;
    messages: Message[];
    backHref?: string;
    banner?: ReactNode;
}) {
    const t = useT();
    const { locale } = usePage<SharedData>().props;
    const form = useForm<{ body: string; files: File[] }>({ body: '', files: [] });
    const picker = useRef<HTMLInputElement>(null);
    const photos = useRef<HTMLInputElement>(null);
    const [emoji, setEmoji] = useState(false);
    // Messages not yet in the reader's language (say, after switching it) are translated on opening the chat.
    const fetched = useAutoTranslate(messages, locale);
    const scroller = useRef<HTMLDivElement>(null);
    const lastId = messages.at(-1)?.id;
    const online = conversation.with.last_seen_at && Date.now() - new Date(conversation.with.last_seen_at).getTime() < 5 * 60 * 1000;

    useEffect(() => {
        scroller.current?.scrollTo({ top: scroller.current.scrollHeight });
    }, [lastId]);

    // When the keyboard opens, the chat shrinks to the space above it: the header stays on top, the box to write right over the keys.
    const panel = useRef<HTMLElement>(null);
    useKeyboardViewport(panel);
    useEffect(() => {
        const keepBottom = () => scroller.current?.scrollTo({ top: scroller.current.scrollHeight });
        window.visualViewport?.addEventListener('resize', keepBottom);
        return () => window.visualViewport?.removeEventListener('resize', keepBottom);
    }, []);

    // The page under a full-screen chat on a phone stays still.
    useEffect(() => {
        if (!window.matchMedia('(max-width: 767px)').matches) return;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = '';
        };
    }, []);

    const send: FormEventHandler = (e) => {
        e.preventDefault();
        if ((!form.data.body.trim() && !form.data.files.length) || form.processing) return;
        form.post(route('messages.store', conversation.id), {
            preserveScroll: true,
            forceFormData: form.data.files.length > 0,
            onSuccess: () => form.reset(),
        });
    };

    const addFiles = (list: FileList | null) => {
        if (list?.length) form.setData('files', [...form.data.files, ...Array.from(list)].slice(0, 10));
    };
    const fileErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('files'))
        .map(([, message]) => message);

    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) send(e);
    };

    return (
        // On phones an open chat takes the whole screen, as in Messenger: its top stays put and the box to write sits at the bottom.
        <section
            ref={panel}
            className="fixed inset-0 z-50 flex flex-col bg-white pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)] md:static md:z-auto md:min-h-0 md:flex-1 md:bg-transparent md:p-0 dark:bg-neutral-900"
        >
            <header className="flex items-center gap-3 border-b border-slate-200 px-3 py-2 dark:border-neutral-800">
                <Link
                    href={backHref ?? route('messages.index')}
                    className="rounded-full p-2 hover:bg-slate-100 md:hidden dark:hover:bg-neutral-800"
                    aria-label={t('Back')}
                >
                    <ArrowLeft className="size-5 rtl:rotate-180" />
                </Link>
                <Link href={route('people.show', conversation.with.id)} className="flex min-w-0 items-center gap-3">
                    <UserAvatar person={{ ...conversation.with, online: !!online }} className="size-10" />
                    <span className="min-w-0">
                        <span dir="auto" className="block truncate font-semibold">
                            {conversation.with.name}
                        </span>
                        <span className="text-muted-foreground block text-[0.8125rem]">
                            {online
                                ? t('Active now')
                                : conversation.with.last_seen_at
                                  ? t('Last seen :time', { time: relativeTime(conversation.with.last_seen_at, locale) })
                                  : ''}
                        </span>
                    </span>
                </Link>
                <div className="ms-auto flex items-center">
                    {conversation.can_call && !conversation.blocked && (
                        <>
                            <button
                                type="button"
                                className="text-brand rounded-full p-2 hover:bg-slate-100 dark:hover:bg-neutral-800"
                                aria-label={t('Audio call')}
                                title={t('Audio call')}
                                onClick={() => startCall(conversation.id, false, conversation.with.name)}
                            >
                                <Phone className="size-5" />
                            </button>
                            <button
                                type="button"
                                className="text-brand rounded-full p-2 hover:bg-slate-100 dark:hover:bg-neutral-800"
                                aria-label={t('Video call')}
                                title={t('Video call')}
                                onClick={() => startCall(conversation.id, true, conversation.with.name)}
                            >
                                <Video className="size-5" />
                            </button>
                        </>
                    )}
                    <ChatMenu conversation={conversation} />
                </div>
            </header>

            {banner}

            <div ref={scroller} className="min-h-0 flex-1 space-y-1 overflow-y-auto px-4 py-4">
                {messages.length === 0 && (
                    <div className="flex flex-col items-center gap-2 py-10 text-center">
                        <UserAvatar person={conversation.with} className="size-20" fallbackClassName="text-2xl" />
                        <div dir="auto" className="font-semibold">
                            {conversation.with.name}
                        </div>
                        <p className="text-muted-foreground text-[0.9375rem]">
                            {t('Say hello! Messages are translated into your friend’s language.')}
                        </p>
                    </div>
                )}
                {messages.map((message, i) => (
                    <Bubble
                        key={message.id}
                        message={message}
                        fetched={fetched('message', message.id)?.body}
                        showTime={i === 0 || gap(messages[i - 1], message)}
                    />
                ))}
            </div>

            {conversation.request && !conversation.blocked && <RequestBar conversation={conversation} />}

            {conversation.blocked ? (
                <div className="text-muted-foreground flex flex-wrap items-center justify-center gap-3 border-t border-slate-200 p-4 text-center text-sm dark:border-neutral-800">
                    {conversation.blocked === 'by_me' || conversation.blocked === 'messages_by_me' ? (
                        <>
                            {conversation.blocked === 'by_me'
                                ? t('You blocked :name.', { name: conversation.with.name })
                                : t('You blocked messages from :name.', { name: conversation.with.name })}
                            <button
                                type="button"
                                className="text-brand font-semibold hover:underline"
                                onClick={() =>
                                    router.delete(
                                        route(
                                            conversation.blocked === 'by_me' ? 'blocks.user.destroy' : 'blocks.messages.destroy',
                                            conversation.with.id,
                                        ),
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {t('Unblock')}
                            </button>
                        </>
                    ) : conversation.blocked === 'friends_only' ? (
                        t(':name takes messages from friends only.', { name: conversation.with.name })
                    ) : (
                        t('You can no longer reply in this chat.')
                    )}
                </div>
            ) : (
                <form
                    onSubmit={send}
                    onDragOver={(e) => e.preventDefault()}
                    onDrop={(e) => {
                        e.preventDefault();
                        addFiles(e.dataTransfer.files);
                    }}
                    className="relative space-y-2 border-t border-slate-200 p-3 dark:border-neutral-800"
                >
                    {form.data.files.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {form.data.files.map((file, i) => (
                                <span
                                    key={i}
                                    className="inline-flex max-w-full items-center gap-1.5 rounded-lg bg-slate-100 py-1 ps-2 pe-1 text-sm dark:bg-neutral-800"
                                >
                                    {file.type.startsWith('image/') ? (
                                        <img src={URL.createObjectURL(file)} alt="" className="size-8 rounded object-cover" />
                                    ) : (
                                        <FileText className="text-muted-foreground size-4 shrink-0" />
                                    )}
                                    <span dir="auto" className="max-w-48 truncate">
                                        {file.name}
                                    </span>
                                    <span className="text-muted-foreground text-xs">{fileSize(file.size)}</span>
                                    <button
                                        type="button"
                                        aria-label={t('Remove')}
                                        className="rounded p-0.5 hover:bg-slate-200 dark:hover:bg-neutral-700"
                                        onClick={() =>
                                            form.setData(
                                                'files',
                                                form.data.files.filter((_, j) => j !== i),
                                            )
                                        }
                                    >
                                        <X className="size-4" />
                                    </button>
                                </span>
                            ))}
                        </div>
                    )}
                    {fileErrors.length > 0 && <p className="text-sm text-red-600">{fileErrors[0]}</p>}
                    {emoji && (
                        <div className="absolute end-14 bottom-16 z-10 grid w-[232px] grid-cols-6 gap-0.5 rounded-xl bg-white p-2 shadow-lg ring-1 ring-black/5 dark:bg-neutral-900 dark:ring-white/10">
                            {EMOJI.map((e) => (
                                <button
                                    key={e}
                                    type="button"
                                    className="rounded-md p-1 text-[1.375rem] leading-none hover:bg-slate-100 dark:hover:bg-neutral-800"
                                    onClick={() => {
                                        form.setData('body', form.data.body + e);
                                        setEmoji(false);
                                    }}
                                >
                                    {e}
                                </button>
                            ))}
                        </div>
                    )}
                    {/* Messenger's bar: photos, a file, the "Aa" box with emoji, and a thumbs-up that turns into Send. */}
                    <div className="flex items-end gap-1">
                        <input
                            ref={picker}
                            type="file"
                            multiple
                            hidden
                            onChange={(e) => {
                                addFiles(e.target.files);
                                e.target.value = '';
                            }}
                        />
                        <input
                            ref={photos}
                            type="file"
                            accept="image/*,video/*"
                            multiple
                            hidden
                            onChange={(e) => {
                                addFiles(e.target.files);
                                e.target.value = '';
                            }}
                        />
                        <button
                            type="button"
                            className={barButton}
                            aria-label={t('Add photos')}
                            title={t('Add photos')}
                            onClick={() => photos.current?.click()}
                        >
                            <ImagePlus />
                        </button>
                        <button
                            type="button"
                            className={barButton}
                            aria-label={t('Attach a file')}
                            title={t('Attach a file')}
                            onClick={() => picker.current?.click()}
                        >
                            <Paperclip />
                        </button>
                        <div className="flex min-w-0 flex-1 items-end rounded-[20px] bg-slate-100 dark:bg-neutral-800">
                            <textarea
                                dir="auto"
                                rows={1}
                                autoFocus
                                value={form.data.body}
                                onChange={(e) => form.setData('body', e.target.value)}
                                onKeyDown={onKeyDown}
                                onPaste={(e) => e.clipboardData.files.length > 0 && addFiles(e.clipboardData.files)}
                                placeholder={t('Aa')}
                                className="field-sizing-content max-h-40 min-h-10 min-w-0 flex-1 resize-none bg-transparent py-2 ps-4 text-[0.9375rem] leading-6 outline-none"
                            />
                            <button type="button" className={barButton} aria-label={t('Emoji')} title={t('Emoji')} onClick={() => setEmoji(!emoji)}>
                                <Smile />
                            </button>
                        </div>
                        {form.data.body.trim() || form.data.files.length ? (
                            <button className={barButton} disabled={form.processing} aria-label={t('Send')} title={t('Send')}>
                                <SendHorizontal className="rtl:rotate-180" />
                            </button>
                        ) : (
                            <button
                                type="button"
                                className={barButton}
                                disabled={form.processing}
                                aria-label={t('Send a like')}
                                title={t('Send a like')}
                                onClick={() => router.post(route('messages.store', conversation.id), { body: '👍' }, { preserveScroll: true })}
                            >
                                <ThumbsUp className="fill-current" />
                            </button>
                        )}
                    </div>
                    {form.progress && <div className="bg-brand h-0.5 rounded" style={{ width: `${form.progress.percentage ?? 0}%` }} />}
                </form>
            )}
        </section>
    );
}

/** A chat a non-friend started: let it in, turn it down, or shut the messenger to them. */
function RequestBar({ conversation }: { conversation: ChatConversation }) {
    const t = useT();
    const button = 'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-semibold';

    return (
        <div className="space-y-2 border-t border-slate-200 bg-slate-50 p-3 text-center dark:border-neutral-800 dark:bg-neutral-950">
            <p className="text-sm">
                {t(':name is not your friend and wants to write to you. Answer to accept, or choose:', { name: conversation.with.name })}
            </p>
            <div className="flex flex-wrap justify-center gap-2">
                <button
                    type="button"
                    className={`${button} bg-brand hover:bg-brand-dark text-white`}
                    onClick={() => router.post(route('messages.accept', conversation.id), {}, { preserveScroll: true })}
                >
                    <Check className="size-4" /> {t('Accept')}
                </button>
                <button
                    type="button"
                    className={`${button} bg-slate-200 hover:bg-slate-300 dark:bg-neutral-800 dark:hover:bg-neutral-700`}
                    onClick={() => router.post(route('messages.decline', conversation.id))}
                >
                    <Trash2 className="size-4" /> {t('Delete')}
                </button>
                <button
                    type="button"
                    className={`${button} bg-slate-200 hover:bg-slate-300 dark:bg-neutral-800 dark:hover:bg-neutral-700`}
                    onClick={() => router.post(route('blocks.messages.store', conversation.with.id), {}, { preserveScroll: true })}
                >
                    <MessageCircleOff className="size-4" /> {t('Block messages')}
                </button>
            </div>
        </div>
    );
}

function ChatMenu({ conversation }: { conversation: ChatConversation }) {
    const t = useT();
    const name = conversation.with.name;
    const messagesBlocked = conversation.blocked === 'messages_by_me';

    return (
        <DropdownMenu>
            <DropdownMenuTrigger className="rounded-full p-2 outline-none hover:bg-slate-100 dark:hover:bg-neutral-800" aria-label={t('More')}>
                <Ellipsis className="size-5" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {conversation.blocked !== 'by_me' && (
                    <DropdownMenuItem
                        onSelect={() =>
                            messagesBlocked
                                ? router.delete(route('blocks.messages.destroy', conversation.with.id), { preserveScroll: true })
                                : window.confirm(t('Block messages from :name? Everything else stays as it is.', { name })) &&
                                  router.post(route('blocks.messages.store', conversation.with.id), {}, { preserveScroll: true })
                        }
                    >
                        <MessageCircleOff className="size-4" /> {messagesBlocked ? t('Unblock messages') : t('Block messages only')}
                    </DropdownMenuItem>
                )}
                {conversation.blocked !== 'by_me' && (
                    <DropdownMenuItem
                        onSelect={() =>
                            window.confirm(t('Block :name? You will stop seeing each other in the club.', { name })) &&
                            router.post(route('blocks.user', conversation.with.id), {}, { preserveScroll: true })
                        }
                    >
                        <Ban className="size-4" /> {t('Block completely')}
                    </DropdownMenuItem>
                )}
                {conversation.blocked === 'by_me' && (
                    <DropdownMenuItem onSelect={() => router.delete(route('blocks.user.destroy', conversation.with.id), { preserveScroll: true })}>
                        <Ban className="size-4" /> {t('Unblock')}
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
