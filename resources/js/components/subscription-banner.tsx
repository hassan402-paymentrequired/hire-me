import { cn } from '@/lib/utils';
import business from '@/routes/business';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';

const TRIAL_WARNING_DAYS = 7;

/**
 * Tells a provider when their free trial is running out or their business is paused for an unpaid plan.
 */
export default function SubscriptionBanner() {
    const page = usePage<SharedData>();
    const status = page.props.auth.user?.subscription;

    if (!status || page.url.startsWith('/business/billing')) {
        return null;
    }

    const daysLeft = status.days_left ?? 0;
    const isExpired = status.state === 'expired';
    const isTrialEnding =
        status.state === 'trial' && daysLeft <= TRIAL_WARNING_DAYS;

    if (!isExpired && !isTrialEnding) {
        return null;
    }

    return (
        <div
            role="status"
            className={cn(
                'mx-4 mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl px-4 py-3 text-sm md:mx-6',
                isExpired
                    ? 'bg-destructive/10 text-destructive'
                    : 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200',
            )}
        >
            <span className="flex-1 font-semibold">
                {isExpired
                    ? 'Your free trial has ended. Clients can’t find or book you until you pick a plan.'
                    : `Your free trial ends in ${daysLeft} day${daysLeft === 1 ? '' : 's'}. Pick a plan to keep taking bookings.`}
            </span>
            <Link
                href={business.billing()}
                className="rounded-xl bg-[#0E3B2E] px-3.5 py-2 text-[13px] font-bold text-white hover:bg-[#0E3B2E]/90"
                prefetch
            >
                {isExpired ? 'Pick a plan' : 'See plans'}
            </Link>
        </div>
    );
}
