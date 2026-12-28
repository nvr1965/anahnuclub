/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { Head, router, usePage } from '@inertiajs/react';
import type { ConfirmationResult, RecaptchaVerifier } from 'firebase/auth';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useEffect, useRef, useState } from 'react';

import { CountryPicker } from '@/components/country-picker';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { countryDialCode, internationalPhone } from '@/lib/countries';
import { useT } from '@/lib/i18n';
import { type SharedData } from '@/types';

interface FirebaseWebConfig {
    apiKey: string;
    authDomain: string;
    projectId: string;
}

/**
 * While signing in by SMS is being tried out, codes go only to Israeli numbers (the same list is set in
 * Firebase's SMS region policy). Add a country code here, and in Firebase, to open it to more countries.
 */
export const PHONE_COUNTRIES = ['IL'];

/** Seconds before the code can be asked for again. */
const RESEND_AFTER = 60;

/** Firebase's own error codes, as the member is told them. */
function useFirebaseError() {
    const t = useT();
    return (error: unknown): string => {
        const code = (error as { code?: string })?.code ?? '';
        switch (code) {
            case 'auth/invalid-phone-number':
            case 'auth/missing-phone-number':
                return t('Check the number: it does not look like a phone number.');
            case 'auth/invalid-verification-code':
            case 'auth/missing-verification-code':
                return t('The code is wrong. Check it and try again.');
            case 'auth/code-expired':
                return t('The code has expired. Please ask for a new one.');
            case 'auth/too-many-requests':
            case 'auth/quota-exceeded':
                return t('Too many attempts. Please try again later.');
            case 'auth/operation-not-allowed':
                return t('Codes cannot be sent to this country.');
            case 'auth/network-request-failed':
                return t('No connection.');
            default:
                return t('Could not send the code. Please try again.');
        }
    };
}

/** The notice that signing in by phone is still being tried out. */
export function TestModeNote({ className = '' }: { className?: string }) {
    const t = useT();
    return (
        <p
            className={`rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-center text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200 ${className}`}
        >
            {t('Test mode: signing in by phone number works only for Israeli numbers for now.')}
        </p>
    );
}

/**
 * Signing in by SMS. Firebase is loaded only on this page: it checks that this is not a robot (an invisible
 * reCAPTCHA), sends the code and checks it, and gives back a signed token that the site checks in turn.
 */
export default function PhoneLogin({ firebase }: { firebase: FirebaseWebConfig }) {
    const t = useT();
    const describe = useFirebaseError();
    const { locale, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    const [country, setCountry] = useState(PHONE_COUNTRIES[0]);
    const [number, setNumber] = useState('');
    const [code, setCode] = useState('');
    const [sentTo, setSentTo] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [wait, setWait] = useState(0);

    const confirmation = useRef<ConfirmationResult | null>(null);
    const verifier = useRef<RecaptchaVerifier | null>(null);
    const captchaBox = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (wait <= 0) return;
        const timer = setTimeout(() => setWait((w) => w - 1), 1000);
        return () => clearTimeout(timer);
    }, [wait]);

    useEffect(() => () => verifier.current?.clear(), []);

    const auth = async () => {
        const { initializeApp, getApps } = await import('firebase/app');
        const { getAuth } = await import('firebase/auth');
        const app = getApps()[0] ?? initializeApp(firebase);
        const instance = getAuth(app);
        instance.languageCode = locale;
        return instance;
    };

    const send = async () => {
        const phone = internationalPhone(country, number);
        if (!phone) {
            setError(t('Check the number: it does not look like a phone number.'));
            return;
        }
        if (!PHONE_COUNTRIES.some((c) => phone.startsWith(`+${countryDialCode(c)}`))) {
            setError(t('For now, codes are sent only to Israeli numbers.'));
            return;
        }
        setBusy(true);
        setError(null);
        try {
            const instance = await auth();
            const { RecaptchaVerifier, signInWithPhoneNumber } = await import('firebase/auth');
            // A fresh invisible reCAPTCHA for every send, in a box that stays on the page through both steps.
            verifier.current?.clear();
            const holder = document.createElement('div');
            captchaBox.current!.replaceChildren(holder);
            verifier.current = new RecaptchaVerifier(instance, holder, { size: 'invisible' });
            confirmation.current = await signInWithPhoneNumber(instance, phone, verifier.current);
            setSentTo(phone);
            setCode('');
            setWait(RESEND_AFTER);
        } catch (e) {
            setError(describe(e));
        } finally {
            setBusy(false);
        }
    };

    const confirm: FormEventHandler = async (e) => {
        e.preventDefault();
        if (!confirmation.current) return;
        setBusy(true);
        setError(null);
        try {
            const result = await confirmation.current.confirm(code.trim());
            const token = await result.user.getIdToken();
            // The site keeps its own session; nothing stays signed in to Firebase in this browser.
            await (await auth()).signOut();
            router.post(route('phone.login.store'), { token }, { onFinish: () => setBusy(false) });
        } catch (err) {
            setError(describe(err));
            setBusy(false);
        }
    };

    const dial = countryDialCode(country);
    const fieldClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-base shadow-xs md:text-sm';

    return (
        <AuthLayout title={t('Log in with your phone number')} description={t('We will send you a code by SMS. No password is needed.')}>
            <Head title={t('Log in with your phone number')} />
            <TestModeNote />

            {!sentTo ? (
                <form
                    className="grid gap-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        send();
                    }}
                >
                    {PHONE_COUNTRIES.length > 1 && (
                        <div className="grid gap-2">
                            <Label>{t('Country')}</Label>
                            <CountryPicker value={country} onChange={setCountry} locale={locale} className={fieldClass} />
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="phone">{t('Phone number')}</Label>
                        <div dir="ltr" className="flex gap-2">
                            {dial && (
                                <span className="text-muted-foreground flex h-9 shrink-0 items-center rounded-md border px-3 text-sm whitespace-nowrap tabular-nums">
                                    +{dial}
                                </span>
                            )}
                            <Input
                                id="phone"
                                type="tel"
                                inputMode="tel"
                                autoComplete="tel-national"
                                required
                                autoFocus
                                value={number}
                                onChange={(e) => setNumber(e.target.value)}
                                placeholder="050 123 4567"
                            />
                        </div>
                        <InputError message={error ?? errors.code} />
                    </div>
                    <Button type="submit" className="w-full" disabled={busy}>
                        {busy && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        {t('Get a code')}
                    </Button>
                </form>
            ) : (
                <form className="grid gap-6" onSubmit={confirm}>
                    <p className="text-muted-foreground text-center text-sm">
                        {t('We sent a code to')}{' '}
                        <span dir="ltr" className="text-foreground font-medium">
                            {sentTo}
                        </span>
                    </p>
                    <div className="grid gap-2">
                        <Label htmlFor="code">{t('Code from the SMS')}</Label>
                        <Input
                            id="code"
                            dir="ltr"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            pattern="[0-9]*"
                            maxLength={6}
                            required
                            autoFocus
                            className="text-center text-lg tracking-[0.4em]"
                            value={code}
                            onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))}
                        />
                        <InputError message={error ?? errors.code} />
                    </div>
                    <Button type="submit" className="w-full" disabled={busy || code.length < 6}>
                        {busy && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        {t('Confirm')}
                    </Button>
                    <div className="flex items-center justify-between text-sm">
                        <button type="button" className="text-muted-foreground hover:text-foreground underline" onClick={() => setSentTo(null)}>
                            {t('Change number')}
                        </button>
                        <button
                            type="button"
                            className="text-muted-foreground hover:text-foreground underline disabled:no-underline disabled:opacity-60"
                            disabled={wait > 0 || busy}
                            onClick={send}
                        >
                            {wait > 0 ? t('Send again in :seconds s', { seconds: wait }) : t('Send the code again')}
                        </button>
                    </div>
                </form>
            )}

            <div ref={captchaBox} />
            <div className="text-muted-foreground text-center text-sm">
                <TextLink href={route('login')}>{t('Log in with email instead')}</TextLink>
            </div>
        </AuthLayout>
    );
}
