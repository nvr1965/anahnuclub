/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { useT } from '@/lib/i18n';
import { Head } from '@inertiajs/react';

import AppearanceTabs from '@/components/appearance-tabs';
import HeadingSmall from '@/components/heading-small';
import { ModePicker } from '@/components/mode-picker';
import { SkinPicker } from '@/components/skin-picker';
import { type BreadcrumbItem } from '@/types';

import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Appearance settings',
        href: '/settings/appearance',
    },
];

export default function Appearance() {
    const t = useT();
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Appearance settings')} />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title={t('Appearance settings')} description={t("Update your account's appearance settings")} />
                    <AppearanceTabs />
                </div>
                <div className="space-y-6">
                    <HeadingSmall
                        title={t('Interface mode')}
                        description={t('How the site is arranged. Friends, the feed, groups and messages stay the same, only the layout changes.')}
                    />
                    <ModePicker />
                </div>
                <div className="space-y-6">
                    <HeadingSmall
                        title={t('Interface style')}
                        description={t('How the feed, the top bar and profiles look. Everything works the same in every style.')}
                    />
                    <SkinPicker />
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
