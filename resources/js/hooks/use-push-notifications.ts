import { enableWebPush } from '@/lib/web-push';
import { useEffect, useRef } from 'react';

export interface PushAuthState {
    user?: { id: string | number } | null;
    vapid_public_key?: string;
}

/**
 * Register for Web Push and send subscription to backend so user gets notifications when not in the app.
 */
export function usePushNotifications(auth?: PushAuthState) {
    const attemptedFor = useRef<string | number | null>(null);
    const userId = auth?.user?.id ?? null;
    const vapidPublicKey = auth?.vapid_public_key;

    useEffect(() => {
        // Once per account, so logging in as someone else moves the notifications to them.
        if (!userId || !vapidPublicKey || attemptedFor.current === userId) {
            return;
        }

        attemptedFor.current = userId;
        enableWebPush(vapidPublicKey).catch((error) =>
            console.error('Web push subscription failed:', error),
        );
    }, [userId, vapidPublicKey]);
}
