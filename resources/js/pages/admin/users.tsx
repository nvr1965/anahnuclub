/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { ActionButton, AdminSearch, Badge, card, type Page, Pager, send } from '@/components/admin-ui';
import { Avatar, AvatarImage } from '@/components/ui/avatar';
import { DropdownMenu, DropdownMenuCheckboxItem, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { DefaultAvatarFallback } from '@/components/user-avatar';
import { BADGES, useBadgeName, UserBadge } from '@/components/user-badge';
import AdminLayout from '@/layouts/admin-layout';
import { countryName } from '@/lib/countries';
import { useT } from '@/lib/i18n';
import { relativeTime } from '@/lib/relative-time';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Row {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    /** Confirmed by SMS, for members who sign in with it. */
    phone: string | null;
    avatar: string | null;
    blocked: boolean;
    verified: boolean;
    is_admin: boolean;
    is_super: boolean;
    rules_accepted_at: string | null;
    posts_count: number;
    level: string;
    badges: string[];
    created_at: string | null;
    last_seen_at: string | null;
    country: string | null;
    locale: string | null;
}

interface Filters {
    sort: string;
    posts: string | null;
    joined: number | null;
    seen: number | string | null;
    rules: string | null;
    lang: string | null;
    country: string | null;
}

const select =
    'rounded-full border-0 bg-white py-1 ps-3 pe-8 text-sm shadow-sm dark:bg-neutral-900 [&:not([data-empty])]:ring-2 [&:not([data-empty])]:ring-brand';

interface Banned {
    id: number;
    email: string;
    name: string | null;
    created_at: string | null;
}

export default function AdminUsers({
    users,
    q,
    filter,
    badge,
    filters: f,
    countries,
    special_badges,
    unverified,
    banned,
    banned_count,
}: {
    users: Page<Row>;
    q: string;
    filter: string | null;
    badge: string | null;
    filters: Filters;
    countries: string[];
    special_badges: string[];
    unverified: number;
    banned: Banned[] | null;
    banned_count: number;
}) {
    const t = useT();
    const { auth, locale, languages } = usePage<SharedData>().props;
    const badgeName = useBadgeName();
    // What narrows the list now, carried over when a tab, the search or another filter changes.
    const current: Record<string, string | number | undefined> = {
        q: q || undefined,
        filter: filter ?? undefined,
        badge: badge ?? undefined,
        sort: f.sort === 'new' ? undefined : f.sort,
        posts: f.posts ?? undefined,
        joined: f.joined ?? undefined,
        seen: f.seen ?? undefined,
        rules: f.rules ?? undefined,
        lang: f.lang ?? undefined,
        country: f.country ?? undefined,
    };
    const narrowed = ['badge', 'posts', 'joined', 'seen', 'rules', 'lang', 'country'].some((k) => current[k] !== undefined) || f.sort !== 'new';
    const apply = (change: Record<string, string | undefined>) =>
        router.get(route('admin.users.index'), { ...current, ...change, page: undefined }, { preserveState: true, preserveScroll: true });
    const pick = (key: string, value: string | number | null, options: [string, string][], all: string, label: string) => (
        <select
            aria-label={label}
            title={label}
            className={select}
            value={value === null || value === undefined ? '' : String(value)}
            data-empty={value === null || value === undefined || (key === 'sort' && value === 'new') ? '' : undefined}
            onChange={(e) => apply({ [key]: e.target.value || undefined })}
        >
            {all && <option value="">{all}</option>}
            {options.map(([v, l]) => (
                <option key={v} value={v}>
                    {l}
                </option>
            ))}
        </select>
    );
    const filters = [
        { key: null, label: t('All') },
        { key: 'unverified', label: `${t('Email not confirmed')} (${unverified})` },
        { key: 'blocked', label: t('Blocked users') },
        { key: 'admins', label: t('Administrators') },
        { key: 'banned', label: `${t('Black list')} (${banned_count})` },
    ];
    // Only sign-ups that never confirmed their email and blocked members can be picked, to confirm or delete them together.
    const selectable = users.data.filter((u) => (!u.verified || u.blocked) && !u.is_admin && !u.is_super).map((u) => u.id);
    const unconfirmedPicked = (ids: number[]) => ids.filter((id) => users.data.some((u) => u.id === id && !u.verified));
    const [selected, setSelected] = useState<number[]>([]);
    const picked = selected.filter((id) => selectable.includes(id));
    const toggle = (id: number) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
    const confirmEmail = (ids: number[]) => {
        send('post', route('admin.users.verify'), { ids });
        setSelected([]);
    };
    const remove = (ids: number[]) => {
        if (
            !confirm(
                t('Delete :count members? Blocked ones go to the black list and cannot sign up again. This cannot be undone.', { count: ids.length }),
            )
        )
            return;
        send('delete', route('admin.users.destroy'), { ids });
        setSelected([]);
    };

    return (
        <AdminLayout title={t('Users')} actions={<AdminSearch value={q} routeName="admin.users.index" params={{ ...current, q: undefined }} />}>
            <div className="mb-3 flex flex-wrap gap-2">
                {filters.map((tab) => (
                    <Link
                        key={tab.label}
                        href={route('admin.users.index', { ...current, filter: tab.key ?? undefined })}
                        className={`rounded-full px-3 py-1 text-sm ${filter === tab.key ? 'bg-brand text-white' : 'bg-white dark:bg-neutral-900'}`}
                    >
                        {tab.label}
                    </Link>
                ))}
            </div>
            {!banned && (
                <div className="mb-3 flex flex-wrap items-center gap-2">
                    {pick(
                        'sort',
                        f.sort,
                        [
                            ['new', t('Newest first')],
                            ['old', t('Oldest first')],
                            ['seen', t('Recently active')],
                            ['posts', t('Most posts')],
                            ['name', t('By name')],
                        ],
                        '',
                        t('Sorting'),
                    )}
                    {pick(
                        'badge',
                        badge,
                        Object.keys(BADGES).map((b) => [b, badgeName(b)]),
                        t('Any role'),
                        t('Role'),
                    )}
                    {pick(
                        'posts',
                        f.posts,
                        [
                            ['with', t('With posts')],
                            ['without', t('Without posts')],
                        ],
                        t('Any posts'),
                        t('Posts'),
                    )}
                    {pick(
                        'joined',
                        f.joined,
                        [
                            ['1', t('Joined today')],
                            ['7', t('Joined this week')],
                            ['30', t('Joined this month')],
                            ['365', t('Joined this year')],
                        ],
                        t('Joined any time'),
                        t('Registration'),
                    )}
                    {pick(
                        'seen',
                        f.seen,
                        [
                            ['1', t('Active today')],
                            ['7', t('Active this week')],
                            ['30', t('Active this month')],
                            ['idle', t('Not active for a month')],
                        ],
                        t('Any activity'),
                        t('Activity'),
                    )}
                    {pick(
                        'rules',
                        f.rules,
                        [
                            ['yes', t('Rules accepted')],
                            ['no', t('Rules not accepted yet')],
                        ],
                        t('Any rules'),
                        t('Rules'),
                    )}
                    {pick(
                        'lang',
                        f.lang,
                        languages.map((l) => [l.code, l.native_name]),
                        t('Any language'),
                        t('Language'),
                    )}
                    {countries.length > 0 &&
                        pick(
                            'country',
                            f.country,
                            countries.map((c) => [c, countryName(c, locale)]),
                            t('Any country'),
                            t('Country'),
                        )}
                    {narrowed && (
                        <Link
                            href={route('admin.users.index', { q: q || undefined, filter: filter ?? undefined })}
                            className="text-brand px-2 text-sm hover:underline"
                        >
                            {t('Reset filters')}
                        </Link>
                    )}
                </div>
            )}
            {selectable.length > 0 && (
                <div className="mb-3 flex flex-wrap items-center gap-3 text-sm">
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="accent-brand size-4"
                            checked={picked.length === selectable.length}
                            onChange={() => setSelected(picked.length === selectable.length ? [] : selectable)}
                        />
                        {t('Select all on this page')}
                    </label>
                    {picked.length > 0 && (
                        <>
                            {unconfirmedPicked(picked).length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => confirmEmail(unconfirmedPicked(picked))}
                                    className="bg-brand rounded-full px-3 py-1 font-medium text-white"
                                >
                                    {t('Confirm email (:count)', { count: unconfirmedPicked(picked).length })}
                                </button>
                            )}
                            <button type="button" onClick={() => remove(picked)} className="rounded-full bg-red-600 px-3 py-1 font-medium text-white">
                                {t('Delete selected (:count)', { count: picked.length })}
                            </button>
                        </>
                    )}
                </div>
            )}
            {banned && (
                <div className={`${card} divide-y dark:divide-neutral-800`}>
                    {banned.length === 0 && <p className="text-muted-foreground p-6 text-center">{t('Nothing found.')}</p>}
                    {banned.map((b) => (
                        <div key={b.id} className="flex flex-wrap items-center gap-3 p-3">
                            <div className="min-w-0 flex-1 basis-40">
                                <div className="font-medium">{b.email}</div>
                                <div className="text-muted-foreground text-xs" dir="auto">
                                    {b.name}
                                    {b.created_at && <> · {new Date(b.created_at).toLocaleDateString(locale)}</>}
                                </div>
                            </div>
                            <ActionButton onClick={() => send('delete', route('admin.users.unban', b.id))}>
                                {t('Remove from the black list')}
                            </ActionButton>
                        </div>
                    ))}
                </div>
            )}
            {!banned && (
                <div className={`${card} divide-y dark:divide-neutral-800`}>
                    {users.data.length === 0 && <p className="text-muted-foreground p-6 text-center">{t('Nothing found.')}</p>}
                    {users.data.map((user) => {
                        const self = user.id === auth.user.id;
                        return (
                            <div key={user.id} className="flex flex-wrap items-center gap-3 p-3">
                                {selectable.length > 0 && (
                                    <input
                                        type="checkbox"
                                        className="accent-brand size-4 disabled:invisible"
                                        disabled={!selectable.includes(user.id)}
                                        checked={selected.includes(user.id)}
                                        onChange={() => toggle(user.id)}
                                    />
                                )}
                                <Link href={route('people.show', user.id)}>
                                    <Avatar className="size-10">
                                        <AvatarImage src={user.avatar ?? undefined} alt="" className="object-cover" />
                                        <DefaultAvatarFallback />
                                    </Avatar>
                                </Link>
                                <div className="min-w-0 flex-[1_1_14rem]">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link href={route('people.show', user.id)} dir="auto" className="font-medium hover:underline">
                                            {user.name}
                                        </Link>
                                        {user.is_super ? (
                                            <Badge tone="brand">{t('Main administrator')}</Badge>
                                        ) : (
                                            user.is_admin && <Badge tone="brand">{t('Administrator')}</Badge>
                                        )}
                                        {user.blocked && <Badge tone="red">{t('Blocked')}</Badge>}
                                        {!user.verified && <Badge>{t('Email not confirmed')}</Badge>}
                                        <UserBadge badge={user.level} size="xs" />
                                        {user.badges.map((b) => (
                                            <UserBadge key={b} badge={b} size="xs" />
                                        ))}
                                    </div>
                                    <div className="text-muted-foreground truncate text-xs">
                                        {user.username && <>@{user.username} · </>}
                                        {user.email && <>{user.email} · </>}
                                        {user.phone && (
                                            <>
                                                <span dir="ltr">{user.phone}</span> ·{' '}
                                            </>
                                        )}
                                        {t(':count posts', { count: user.posts_count })}
                                        {user.country && <> · {countryName(user.country, locale)}</>}
                                        {user.locale && <> · {languages.find((l) => l.code === user.locale)?.native_name ?? user.locale}</>}
                                    </div>
                                    <div className="text-muted-foreground text-xs">
                                        {user.created_at &&
                                            t('Registered :date', {
                                                date: new Date(user.created_at).toLocaleString(locale, { dateStyle: 'short', timeStyle: 'short' }),
                                            })}
                                        {user.last_seen_at && <> · {relativeTime(user.last_seen_at, locale)}</>}
                                        {' · '}
                                        {user.rules_accepted_at
                                            ? t('Rules accepted :date', { date: new Date(user.rules_accepted_at).toLocaleDateString(locale) })
                                            : t('Rules not accepted yet')}
                                    </div>
                                </div>
                                {!self && !user.is_super && (
                                    <div className="flex flex-wrap gap-1">
                                        {!user.verified && <ActionButton onClick={() => confirmEmail([user.id])}>{t('Confirm email')}</ActionButton>}
                                        {user.posts_count > 0 && (
                                            <Link
                                                href={route('admin.posts.index', { user: user.id })}
                                                className="text-brand hover:bg-brand-soft rounded-md px-2.5 py-1 text-xs font-medium"
                                            >
                                                {t('Posts')}
                                            </Link>
                                        )}
                                        <Link
                                            href={route('admin.logins.index', { user: user.id })}
                                            className="text-brand hover:bg-brand-soft rounded-md px-2.5 py-1 text-xs font-medium"
                                        >
                                            {t('Logins')}
                                        </Link>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger className="text-brand hover:bg-brand-soft rounded-md px-2.5 py-1 text-xs font-medium">
                                                {t('Badges')}
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {special_badges.map((b) => (
                                                    <DropdownMenuCheckboxItem
                                                        key={b}
                                                        checked={user.badges.includes(b)}
                                                        onSelect={(e) => e.preventDefault()}
                                                        onCheckedChange={(on) => send('put', route('admin.users.badge', user.id), { badge: b, on })}
                                                    >
                                                        <UserBadge badge={b} size="xs" />
                                                    </DropdownMenuCheckboxItem>
                                                ))}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                        <ActionButton onClick={() => send('patch', route('admin.users.update', user.id), { blocked: !user.blocked })}>
                                            {user.blocked ? t('Unblock') : t('Block')}
                                        </ActionButton>
                                        <ActionButton
                                            onClick={() => send('patch', route('admin.users.update', user.id), { is_admin: !user.is_admin })}
                                        >
                                            {user.is_admin ? t('Remove admin') : t('Make admin')}
                                        </ActionButton>
                                        {!user.is_admin && (
                                            <ActionButton
                                                danger
                                                onClick={() =>
                                                    confirm(t('Block :name and delete all their posts and comments?', { name: user.name })) &&
                                                    send('post', route('admin.users.purge', user.id))
                                                }
                                            >
                                                {t('Delete as spam')}
                                            </ActionButton>
                                        )}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}
            {!banned && <Pager page={users} />}
        </AdminLayout>
    );
}
