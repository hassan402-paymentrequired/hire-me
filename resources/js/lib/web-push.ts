import { store } from '@/routes/push-subscription';

/**
 * - `ask`: supported, the user hasn't chosen yet
 * - `install`: iPhone or iPad, which only allow it once the app is on the home screen
 */
export type WebPushStatus =
    | 'on'
    | 'ask'
    | 'blocked'
    | 'install'
    | 'unsupported';

const isAppleMobile = (): boolean =>
    /iPhone|iPad|iPod/.test(navigator.userAgent) ||
    // iPads introduce themselves as Macs, but Macs have no touch screen
    (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);

export function getWebPushStatus(): WebPushStatus {
    if (typeof window === 'undefined') return 'unsupported';

    const isSupported =
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window;

    if (!isSupported) {
        const isInstalled = window.matchMedia(
            '(display-mode: standalone)',
        ).matches;

        return isAppleMobile() && !isInstalled ? 'install' : 'unsupported';
    }

    if (Notification.permission === 'granted') return 'on';

    return Notification.permission === 'denied' ? 'blocked' : 'ask';
}

/** Convert a base64url VAPID key to the bytes pushManager.subscribe() expects. */
function urlBase64ToUint8Array(base64String: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding)
        .replace(/-/g, '+')
        .replace(/_/g, '/');

    return Uint8Array.from(atob(base64), (char) => char.charCodeAt(0));
}

const toBase64 = (buffer: ArrayBuffer): string =>
    btoa(String.fromCharCode(...new Uint8Array(buffer)));

function getCsrfToken(): string | null {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

async function saveSubscription(subscription: PushSubscription): Promise<void> {
    const p256dh = subscription.getKey('p256dh');
    const auth = subscription.getKey('auth');

    if (!p256dh || !auth) throw new Error('Push subscription has no keys');

    const csrf = getCsrfToken();
    const response = await fetch(store.url(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            ...(csrf ? { 'X-XSRF-TOKEN': csrf } : {}),
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            endpoint: subscription.endpoint,
            keys: { p256dh: toBase64(p256dh), auth: toBase64(auth) },
            contentEncoding: (PushManager.supportedContentEncodings || [
                'aesgcm',
            ])[0],
        }),
    });

    if (!response.ok) {
        throw new Error(`Failed to save push subscription: ${response.status}`);
    }
}

/**
 * Ask for permission if needed, then link this browser to the signed-in user.
 * Throws when permission was given but the browser could not be linked.
 */
export async function enableWebPush(
    vapidPublicKey: string,
): Promise<WebPushStatus> {
    const status = getWebPushStatus();
    if (status !== 'ask' && status !== 'on') return status;

    // Must come before any other await: Safari only allows it straight after a tap.
    await Notification.requestPermission();
    if (Notification.permission !== 'granted') return getWebPushStatus();

    await navigator.serviceWorker.register('/sw.js', { scope: '/' });
    const registration = await navigator.serviceWorker.ready;

    const subscription =
        (await registration.pushManager.getSubscription()) ??
        (await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
        }));

    await saveSubscription(subscription);

    return 'on';
}
