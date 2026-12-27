/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { Badge, card } from '@/components/admin-ui';
import AdminLayout from '@/layouts/admin-layout';
import { useT } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface SocialService {
    id: 'google' | 'facebook' | 'firebase';
    /** For Firebase, the domain to add to its Authorized domains. */
    redirect: string;
    fields: { path: string; env: string; label: string; secret: boolean; value: string; source: 'admin' | 'env' | null }[];
}

const socialLabels: Record<SocialService['id'], string> = { google: 'Google', facebook: 'Facebook', firebase: 'Firebase (SMS)' };

/** The keys of one service; a value entered here takes the place of the one in .env. */
function SocialKeys({ service }: { service: SocialService }) {
    const t = useT();
    const [values, setValues] = useState<Record<string, string>>({});
    const ready = service.fields.every((f) => f.source !== null);
    const save = (patch: Record<string, string>) =>
        router.put(route('admin.social-login.update', service.id), { values: patch }, { preserveScroll: true, onSuccess: () => setValues({}) });

    return (
        <form
            className="space-y-2 rounded-md bg-slate-50 p-3 dark:bg-neutral-800/50"
            onSubmit={(e) => {
                e.preventDefault();
                const patch = Object.fromEntries(Object.entries(values).filter(([, v]) => v.trim() !== ''));
                if (Object.keys(patch).length) save(patch);
            }}
        >
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold">{socialLabels[service.id]}</span>
                {ready ? <Badge tone="green">{t('The button is on the site')}</Badge> : <Badge tone="gray">{t('Not set up')}</Badge>}
            </div>
            <div className="text-muted-foreground text-xs">
                {service.id === 'firebase'
                    ? t('Domain to add in Firebase under Authorized domains:')
                    : t('Redirect address to enter in the service:')}{' '}
                <span dir="ltr" className="font-mono break-all select-all">
                    {service.redirect}
                </span>
            </div>
            {service.fields.map((f) => (
                <div key={f.path} className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-xs">{f.label}</span>
                        {f.source === 'admin' && <Badge tone="green">{t('Saved here')}</Badge>}
                        {f.source === 'env' && <Badge tone="gray">{t('From .env')}</Badge>}
                        {f.source === 'admin' && (
                            <button type="button" className="text-xs text-red-600 hover:underline" onClick={() => save({ [f.path]: '' })}>
                                {t('Remove')}
                            </button>
                        )}
                    </div>
                    <input
                        type={f.secret ? 'password' : 'text'}
                        dir="ltr"
                        autoComplete="off"
                        className="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 font-mono dark:border-neutral-700 dark:bg-neutral-900"
                        placeholder={f.value || t('Not set')}
                        value={values[f.path] ?? ''}
                        onChange={(e) => setValues((all) => ({ ...all, [f.path]: e.target.value }))}
                    />
                </div>
            ))}
            <button
                type="submit"
                disabled={!Object.values(values).some((v) => v.trim() !== '')}
                className="bg-brand hover:bg-brand-dark rounded-md px-4 py-1.5 text-sm font-semibold text-white disabled:opacity-40"
            >
                {t('Save key')}
            </button>
        </form>
    );
}

interface Stats {
    users: number;
    blocked: number;
    admins: number;
    groups: number;
    posts: number;
    posts_week: number;
    comments: number;
    translations: number;
}

export default function AdminIndex({
    stats,
    mail,
    social,
    translation_driver,
}: {
    stats: Stats;
    mail: { mailer: string; problems: string[] };
    social: SocialService[];
    translation_driver: string;
}) {
    const t = useT();
    const [test, setTest] = useState<'busy' | { ok: boolean; text: string } | null>(null);
    const sendTest = async () => {
        setTest('busy');
        const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        try {
            const response = await fetch(route('admin.mail.test'), {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
            });
            setTest(response.ok ? await response.json() : { ok: false, text: `HTTP ${response.status}` });
        } catch {
            setTest({ ok: false, text: t('No connection.') });
        }
    };
    const tiles = [
        { label: t('Users'), value: stats.users, note: t(':count blocked', { count: stats.blocked }), href: route('admin.users.index') },
        { label: t('Administrators'), value: stats.admins, href: route('admin.users.index', { filter: 'admins' }) },
        { label: t('Posts'), value: stats.posts, note: t(':count this week', { count: stats.posts_week }), href: route('admin.posts.index') },
        { label: t('Comments'), value: stats.comments },
        { label: t('Groups'), value: stats.groups, href: route('admin.groups.index') },
        {
            label: t('Stored translations'),
            value: stats.translations,
            note: translation_driver === 'null' ? t('Translation is off') : translation_driver,
        },
    ];

    return (
        <AdminLayout title={t('Overview')}>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {tiles.map((tile) => {
                    const body = (
                        <>
                            <div className="text-muted-foreground text-sm">{tile.label}</div>
                            <div className="mt-1 text-3xl font-semibold tabular-nums">{tile.value.toLocaleString()}</div>
                            {tile.note && <div className="text-muted-foreground mt-1 text-xs">{tile.note}</div>}
                        </>
                    );
                    return tile.href ? (
                        <Link key={tile.label} href={tile.href} className={`${card} p-4 transition hover:shadow-md`}>
                            {body}
                        </Link>
                    ) : (
                        <div key={tile.label} className={`${card} p-4`}>
                            {body}
                        </div>
                    );
                })}
            </div>

            <div className={`${card} mt-4 space-y-2 p-4 text-sm`}>
                <div className="font-semibold">{t('Letters')}</div>
                {mail.problems.length ? (
                    mail.problems.map((problem) => (
                        <p key={problem} className="text-red-600 dark:text-red-400">
                            {problem}
                        </p>
                    ))
                ) : (
                    <p className="text-muted-foreground">{t('Letters are sent with :mailer and no problems were found.', { mailer: mail.mailer })}</p>
                )}
                <button
                    type="button"
                    onClick={sendTest}
                    disabled={test === 'busy'}
                    className="rounded-md border border-slate-300 px-3 py-1.5 hover:bg-slate-50 disabled:opacity-60 dark:border-neutral-700 dark:hover:bg-neutral-800"
                >
                    {test === 'busy' ? t('Sending…') : t('Send me a test letter')}
                </button>
                {test && test !== 'busy' && (
                    <p className={test.ok ? 'text-green-700 dark:text-green-400' : 'text-red-600 dark:text-red-400'}>{test.text}</p>
                )}
            </div>

            <div className={`${card} mt-4 space-y-3 p-4 text-sm`}>
                <div className="font-semibold">{t('Sign in with Google, Facebook and by SMS')}</div>
                <p className="text-muted-foreground">
                    {t(
                        'Keys can be entered here or written into the .env file on the server. A key entered here is stored encrypted and takes the place of the one in .env.',
                    )}
                </p>
                <div className="grid gap-3 lg:grid-cols-2">
                    {social.map((service) => (
                        <SocialKeys key={service.id} service={service} />
                    ))}
                </div>
            </div>
        </AdminLayout>
    );
}
