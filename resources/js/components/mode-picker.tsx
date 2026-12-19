/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';

const bar = (w: string) => <span className={`block h-1 ${w} rounded-full bg-slate-300`} />;

/** Classic: the top bar, the menu, a post card. */
function ClassicPreview() {
    return (
        <span aria-hidden className="flex h-24 flex-col gap-1 rounded-md bg-slate-100 p-1.5 dark:bg-neutral-800">
            <span className="flex h-2.5 items-center justify-center gap-1 rounded-sm bg-white dark:bg-neutral-700">
                {[0, 1, 2, 3].map((i) => (
                    <span key={i} className="bg-brand size-1.5 rounded-full" />
                ))}
            </span>
            <span className="flex flex-1 gap-1">
                <span className="flex w-1/5 flex-col gap-1 pt-1">
                    {bar('w-full')}
                    {bar('w-3/4')}
                </span>
                <span className="flex flex-1 flex-col gap-1 rounded-sm bg-white p-1 dark:bg-neutral-700">
                    {bar('w-2/3')}
                    <span className="h-6 rounded-sm bg-gradient-to-br from-amber-200 to-rose-300" />
                </span>
                <span className="flex w-1/6 flex-col gap-1 pt-1">{bar('w-full')}</span>
            </span>
        </span>
    );
}

/** Haverim: groups (square) and people (round) in one list, the open group beside it. */
function HaverimPreview() {
    const tints = ['from-orange-500 to-rose-600', 'from-blue-500 to-indigo-600', 'from-purple-500 to-pink-500'];
    return (
        <span aria-hidden className="flex h-24 flex-col gap-1 rounded-md bg-slate-100 p-1.5 dark:bg-neutral-800">
            <span className="h-2.5 rounded-sm bg-white dark:bg-neutral-700" />
            <span className="flex flex-1 gap-1">
                <span className="flex w-2/5 flex-col gap-1 rounded-sm bg-white p-1 dark:bg-neutral-700">
                    {tints.map((tint) => (
                        <span key={tint} className="flex items-center gap-1">
                            <span className={`size-2.5 shrink-0 rounded-[3px] bg-gradient-to-br ${tint}`} />
                            {bar('flex-1')}
                        </span>
                    ))}
                    {[0, 1].map((i) => (
                        <span key={i} className="flex items-center gap-1">
                            <span className="bg-brand/40 size-2.5 shrink-0 rounded-full" />
                            {bar('flex-1')}
                        </span>
                    ))}
                </span>
                <span className="flex flex-1 flex-col overflow-hidden rounded-sm bg-white dark:bg-neutral-700">
                    <span className="h-3 bg-gradient-to-br from-orange-500 to-rose-600" />
                    <span className="flex flex-1 flex-col justify-end gap-1 p-1">
                        <span className="h-2.5 w-3/4 rounded-full border border-slate-200 dark:border-neutral-600" />
                        <span className="from-header-from to-header-to h-2 w-1/2 self-end rounded-full bg-gradient-to-r" />
                    </span>
                </span>
            </span>
        </span>
    );
}

/** Classic or Haverim: the choice opens that site at once (the messenger or the feed), and the server keeps it for the member. */
export function ModePicker() {
    const t = useT();
    const { ui_mode } = usePage<SharedData>().props;
    const modes = [
        {
            key: 'classic' as const,
            name: t('Classic'),
            about: t('The feed, groups and messages in sections of their own'),
            preview: <ClassicPreview />,
        },
        {
            key: 'haverim' as const,
            name: 'Haverim',
            about: t('Groups and private chats in one place, everyone writes in their own language'),
            preview: <HaverimPreview />,
        },
    ];

    return (
        <div className="grid grid-cols-2 gap-3">
            {modes.map((mode) => {
                const on = ui_mode === mode.key;
                return (
                    <button
                        key={mode.key}
                        type="button"
                        aria-pressed={on}
                        onClick={() => !on && router.post(route('ui-mode.update'), { mode: mode.key })}
                        className={cn(
                            'relative flex flex-col gap-2 rounded-xl border bg-white p-2.5 text-start transition dark:bg-neutral-900',
                            on
                                ? 'border-brand ring-brand-soft dark:ring-brand/20 ring-4'
                                : 'border-slate-200 hover:border-slate-300 dark:border-neutral-700',
                        )}
                    >
                        {on && (
                            <span className="bg-brand absolute end-3 top-3 flex size-5 items-center justify-center rounded-full text-white">
                                <Check className="size-3.5" strokeWidth={3} />
                            </span>
                        )}
                        {mode.preview}
                        <span className="font-semibold">
                            {mode.name}
                            {mode.key === 'haverim' && (
                                <span className="ms-1.5 rounded bg-emerald-600 px-1.5 py-0.5 align-[2px] text-[0.6875rem] font-semibold text-white">
                                    {t('New feature')}
                                </span>
                            )}
                        </span>
                        <span className="text-muted-foreground text-[0.8125rem] leading-snug">{mode.about}</span>
                    </button>
                );
            })}
        </div>
    );
}
