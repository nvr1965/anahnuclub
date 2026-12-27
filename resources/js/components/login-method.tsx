/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

import { useT } from '@/lib/i18n';

/** How a login in the journal was made. */
export function useLoginMethod() {
    const t = useT();
    const names: Record<string, string> = {
        password: t('Password'),
        register: t('Sign-up'),
        remember: t('Remember me'),
        session: t('Return visit'),
        google: 'Google',
        facebook: 'Facebook',
        phone: t('SMS code'),
    };

    return (method: string) => names[method] ?? method;
}
