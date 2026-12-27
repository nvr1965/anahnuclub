/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { useT } from '@/lib/i18n';

/** A number new to the site, just confirmed by SMS: a name and the rules, and the account is made. */
export default function PhoneFinish({ phone }: { phone: string }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm<{ name: string; terms: boolean }>({ name: '', terms: false });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('phone.register'));
    };

    return (
        <AuthLayout title={t('Create an account')} description={t('The number is confirmed. What is your name?')}>
            <Head title={t('Create an account')} />
            <form className="grid gap-6" onSubmit={submit}>
                <p className="text-muted-foreground text-center text-sm">
                    <span dir="ltr" className="text-foreground font-medium">
                        {phone}
                    </span>
                </p>
                <div className="grid gap-2">
                    <Label htmlFor="name">{t('Name')}</Label>
                    <Input
                        id="name"
                        required
                        autoFocus
                        autoComplete="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        disabled={processing}
                        placeholder={t('Full name')}
                    />
                    <InputError message={errors.name} />
                </div>

                <div className="grid gap-1">
                    <label className="flex items-start gap-3 text-sm">
                        <input
                            type="checkbox"
                            required
                            className="accent-brand mt-0.5 size-4 shrink-0"
                            checked={data.terms}
                            onChange={(e) => setData('terms', e.target.checked)}
                            disabled={processing}
                        />
                        <span>
                            {t('I am 16 or older and accept the')}{' '}
                            <a href="/p/terms" target="_blank" rel="noreferrer" className="text-foreground underline underline-offset-4">
                                {t('terms of use')}
                            </a>{' '}
                            {t('and the')}{' '}
                            <a href="/p/rules" target="_blank" rel="noreferrer" className="text-foreground underline underline-offset-4">
                                {t('community rules')}
                            </a>
                        </span>
                    </label>
                    <InputError message={errors.terms} />
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    {t('Create account')}
                </Button>
            </form>
        </AuthLayout>
    );
}
