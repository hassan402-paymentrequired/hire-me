import {
    type PushAuthState,
    usePushNotifications,
} from '@/hooks/use-push-notifications';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface PushNotificationSetupProps {
    auth?: PushAuthState;
}

/**
 * Renders nothing. Registers the signed-in user for Web Push so they receive
 * notifications when not in the app. It sits outside the Inertia pages, so it
 * follows page visits to notice when someone logs in without a full reload.
 */
export function PushNotificationSetup({ auth }: PushNotificationSetupProps) {
    const [currentAuth, setCurrentAuth] = useState(auth);

    useEffect(
        () =>
            router.on('navigate', (event) =>
                setCurrentAuth(
                    event.detail.page.props.auth as PushAuthState | undefined,
                ),
            ),
        [],
    );

    usePushNotifications(currentAuth);

    return null;
}
