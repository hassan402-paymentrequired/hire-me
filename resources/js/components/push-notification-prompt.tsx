import { Spinner } from '@/components/ui/spinner';
import type { PushAuthState } from '@/hooks/use-push-notifications';
import { enableWebPush, getWebPushStatus } from '@/lib/web-push';
import { usePage } from '@inertiajs/react';
import { BellRing } from 'lucide-react';
import { useState } from 'react';

const MESSAGES = {
    ask: 'Get booking updates on this device, even when Proxideck is closed.',
    install:
        'To get booking updates on your iPhone or iPad, tap Share, then "Add to Home Screen", and open Proxideck from there.',
    blocked:
        'Notifications are blocked. Allow them for Proxideck in your browser settings.',
};

/** Offers pop-up notifications on this device. Shows nothing once they are on. */
export function PushNotificationPrompt() {
    const { auth } = usePage<{ auth?: PushAuthState }>().props;
    const vapidPublicKey = auth?.vapid_public_key;
    const [status, setStatus] = useState(getWebPushStatus);
    const [isSaving, setIsSaving] = useState(false);
    const [hasFailed, setHasFailed] = useState(false);

    if (!vapidPublicKey) return null;
    if ((status === 'on' && !hasFailed) || status === 'unsupported')
        return null;

    const turnOn = async () => {
        setIsSaving(true);
        setHasFailed(false);
        try {
            setStatus(await enableWebPush(vapidPublicKey));
        } catch (error) {
            console.error('Web push subscription failed:', error);
            setHasFailed(true);
        } finally {
            setIsSaving(false);
        }
    };

    const message = status === 'on' ? MESSAGES.ask : MESSAGES[status];
    const canTurnOn = status === 'ask' || hasFailed;

    return (
        <div className="mx-4 mt-3.5 flex gap-3 rounded-2xl bg-mint p-3.5 text-forest">
            <BellRing className="mt-0.5 size-5 shrink-0" aria-hidden />
            <div className="flex min-w-0 flex-1 flex-col items-start gap-2.5">
                <p className="text-sm leading-snug" role="status">
                    {hasFailed
                        ? 'We couldn’t turn on notifications. Please try again.'
                        : message}
                </p>
                {canTurnOn && (
                    <button
                        type="button"
                        onClick={turnOn}
                        disabled={isSaving}
                        className="flex h-11 items-center gap-2 rounded-full bg-forest px-5 text-sm font-bold text-white transition hover:bg-forest/90 disabled:opacity-60"
                    >
                        {isSaving && <Spinner className="size-4" />}
                        Turn on notifications
                    </button>
                )}
            </div>
        </div>
    );
}
