import KeenIcon from '@/components/keen-icon';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import business from '@/routes/business';
import { BreadcrumbItem, type SubscriptionStatus } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';

interface Plan {
    id: string;
    name: string;
    slug: string;
    price: number;
    duration_days: number;
    description?: string | null;
    features?: string[];
}

interface SubscriptionSummary {
    id: string;
    status: string;
    starts_at: string;
    ends_at: string;
    plan?: {
        id?: string;
        name?: string;
        price?: number;
        duration_days?: number;
    } | null;
}

const defaultPlanFeatures = [
    'Listed on the Proxideck marketplace',
    'Unlimited bookings',
];

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: business.dashboard().url },
    { title: 'Billing', href: '/business/billing' },
];

export default function ProviderBillingPage({
    status,
    plans,
    currentSubscription,
    history,
}: {
    status: SubscriptionStatus;
    plans: Plan[];
    currentSubscription: SubscriptionSummary | null;
    history: Array<{
        id: string;
        status: string;
        starts_at: string;
        ends_at: string;
        plan_name?: string | null;
        price?: number;
    }>;
}) {
    const form = useForm({ plan_id: '' });

    const subscribe = (planId: string) => {
        form.setData('plan_id', planId);
        form.transform(() => ({ plan_id: planId }));
        form.post(business.billing.subscribe().url, { preserveScroll: true });
    };

    const daysLeft = status.days_left ?? 0;
    const statusCopy = {
        active: {
            title: `You’re on ${status.plan_name ?? 'a paid plan'}`,
            body: status.ends_at
                ? `Paid until ${format(parseISO(status.ends_at), 'd MMM yyyy')}. Pay again any time to add another month.`
                : 'Your plan is active.',
            badge: `${daysLeft} day${daysLeft === 1 ? '' : 's'} left`,
            tone: 'ok',
        },
        trial: {
            title: 'You’re on your free trial',
            body: status.ends_at
                ? `Everything is included until ${format(parseISO(status.ends_at), 'd MMM yyyy')}. Pick a plan before then to keep taking bookings.`
                : 'Everything is included during your trial.',
            badge: `${daysLeft} day${daysLeft === 1 ? '' : 's'} left`,
            tone: daysLeft <= 5 ? 'warn' : 'ok',
        },
        expired: {
            title: 'Your business is paused',
            body: 'Clients can’t find or book you until you pick a plan. Your existing bookings are not affected.',
            badge: 'Not taking bookings',
            tone: 'danger',
        },
        disabled: {
            title: 'Plans are not switched on',
            body: '',
            badge: '',
            tone: 'ok',
        },
    }[status.state];
    const card =
        'rounded-[20px] border border-[#0E3B2E]/10 bg-card shadow-[0_1px_2px_rgba(19,32,27,0.04)] dark:border-white/10';
    const formatDate = (value: string) => format(parseISO(value), 'd MMM yyyy');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Billing" />

            <div className="flex flex-col gap-[22px] p-4 md:p-6">
                <header className="flex flex-col gap-1">
                    <span className="text-[13px] text-muted-foreground">
                        Account
                    </span>
                    <h1 className="font-[Sora] text-[28px] font-bold tracking-[-0.02em] text-foreground">
                        Billing
                    </h1>
                    <span className="text-sm text-muted-foreground">
                        Your Proxideck plan. Clients still pay you directly at
                        the visit.
                    </span>
                </header>

                {/* Plan status */}
                <section
                    className={cn(
                        card,
                        'flex flex-wrap items-center gap-4 px-5 py-[18px]',
                        statusCopy.tone === 'danger' &&
                            'border-destructive/30 bg-destructive/5',
                    )}
                >
                    <div
                        className={cn(
                            'flex size-11 shrink-0 items-center justify-center rounded-xl',
                            statusCopy.tone === 'danger'
                                ? 'bg-destructive/10 text-destructive'
                                : 'bg-[#E6F4EC] text-[#0E3B2E] dark:bg-[#0E3B2E] dark:text-[#C8F169]',
                        )}
                    >
                        <KeenIcon
                            name="receipt-square"
                            className="text-[22px]"
                        />
                    </div>
                    <div className="flex flex-[1_1_300px] flex-col gap-0.5">
                        <span className="text-[15px] font-bold text-foreground">
                            {statusCopy.title}
                        </span>
                        <span className="text-[13px] text-muted-foreground">
                            {statusCopy.body}
                        </span>
                    </div>
                    {statusCopy.badge && (
                        <span
                            className={cn(
                                'rounded-full px-2.5 py-1 text-xs font-bold',
                                statusCopy.tone === 'ok' &&
                                    'bg-[#E6F4EC] text-[#1F6B43] dark:bg-[#0E3B2E] dark:text-[#C8F169]',
                                statusCopy.tone === 'warn' &&
                                    'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
                                statusCopy.tone === 'danger' &&
                                    'bg-destructive/10 text-destructive',
                            )}
                        >
                            {statusCopy.badge}
                        </span>
                    )}
                </section>

                {/* Plans */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {plans.map((plan) => {
                        const isCurrent =
                            currentSubscription?.plan?.id === plan.id;

                        return (
                            <article
                                key={plan.id}
                                className={cn(
                                    'flex flex-col gap-4 rounded-[22px] p-[22px]',
                                    isCurrent
                                        ? 'bg-[#0E3B2E] text-white'
                                        : card,
                                )}
                            >
                                <div className="flex items-center justify-between gap-3">
                                    <span
                                        className={cn(
                                            'font-[Sora] text-[17px] font-semibold',
                                            !isCurrent && 'text-foreground',
                                        )}
                                    >
                                        {plan.name}
                                    </span>
                                    {isCurrent && (
                                        <span className="rounded-full bg-[#C8F169] px-2.5 py-1 text-xs font-bold text-[#0E3B2E]">
                                            Current plan
                                        </span>
                                    )}
                                </div>
                                <div className="flex items-baseline gap-1.5">
                                    <span
                                        className={cn(
                                            'font-[Sora] text-[32px] font-bold',
                                            isCurrent
                                                ? 'text-[#C8F169]'
                                                : 'text-[#0E3B2E] dark:text-[#C8F169]',
                                        )}
                                    >
                                        ₦{plan.price.toLocaleString()}
                                    </span>
                                    <span
                                        className={cn(
                                            'text-[13px]',
                                            isCurrent
                                                ? 'text-white/70'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        / month
                                    </span>
                                </div>
                                {plan.description && (
                                    <p
                                        className={cn(
                                            '-mt-2 text-[13px]',
                                            isCurrent
                                                ? 'text-white/70'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {plan.description}
                                    </p>
                                )}
                                <ul className="flex flex-1 flex-col gap-2.5">
                                    {(plan.features?.length
                                        ? plan.features
                                        : defaultPlanFeatures
                                    ).map((feature) => (
                                        <li
                                            key={feature}
                                            className="flex items-start gap-2.5 text-[13px] leading-snug"
                                        >
                                            <KeenIcon
                                                name="check"
                                                className={cn(
                                                    'mt-0.5 text-sm',
                                                    isCurrent
                                                        ? 'text-[#C8F169]'
                                                        : 'text-[#1F6B43] dark:text-[#C8F169]',
                                                )}
                                            />
                                            <span
                                                className={
                                                    isCurrent
                                                        ? 'text-white'
                                                        : 'text-foreground'
                                                }
                                            >
                                                {feature}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                                <button
                                    type="button"
                                    disabled={form.processing}
                                    onClick={() => subscribe(plan.id)}
                                    className={cn(
                                        'flex h-12 items-center justify-center gap-2 rounded-xl text-sm font-bold disabled:opacity-60',
                                        isCurrent
                                            ? 'bg-[#C8F169] text-[#0E3B2E] hover:bg-[#C8F169]/90'
                                            : 'border border-[#0E3B2E]/15 text-foreground hover:bg-muted dark:border-white/15',
                                    )}
                                >
                                    {form.processing &&
                                        form.data.plan_id === plan.id && (
                                            <Spinner />
                                        )}
                                    {isCurrent
                                        ? 'Pay for another month'
                                        : currentSubscription
                                          ? `Switch to ${plan.name}`
                                          : `Pay ₦${plan.price.toLocaleString()} with Paystack`}
                                </button>
                                {!isCurrent && currentSubscription && (
                                    <span className="-mt-2 text-center text-xs text-muted-foreground">
                                        Starts right away. Days left on your
                                        current plan are not carried over.
                                    </span>
                                )}
                            </article>
                        );
                    })}
                    {plans.length === 0 && (
                        <div
                            className={cn(
                                card,
                                'col-span-full py-12 text-center text-sm text-muted-foreground',
                            )}
                        >
                            No subscription plans are available yet.
                        </div>
                    )}
                </div>

                {/* History */}
                <section className={cn(card, 'overflow-hidden')}>
                    <div className="px-[22px] py-[18px]">
                        <h2 className="font-[Sora] text-lg font-semibold text-foreground">
                            Billing history
                        </h2>
                    </div>
                    {history.length === 0 ? (
                        <div className="border-t border-[#0E3B2E]/[0.07] py-10 text-center text-sm text-muted-foreground dark:border-white/10">
                            No subscription activity yet.
                        </div>
                    ) : (
                        <ul>
                            {history.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-center gap-x-6 gap-y-1.5 border-t border-[#0E3B2E]/[0.07] px-[22px] py-4 dark:border-white/10"
                                >
                                    <span className="flex-[1_1_200px] text-sm font-bold text-foreground">
                                        {item.plan_name || 'Plan'}
                                    </span>
                                    <span className="text-[13px] whitespace-nowrap text-muted-foreground md:w-[200px]">
                                        {formatDate(item.starts_at)} –{' '}
                                        {formatDate(item.ends_at)}
                                    </span>
                                    <span className="font-[Sora] font-bold text-foreground md:w-[110px]">
                                        ₦
                                        {Number(
                                            item.price || 0,
                                        ).toLocaleString()}
                                    </span>
                                    <span
                                        className={cn(
                                            'ml-auto rounded-full px-2.5 py-1 text-xs font-bold capitalize',
                                            item.status === 'active' ||
                                                item.status === 'upcoming'
                                                ? 'bg-[#E6F4EC] text-[#1F6B43] dark:bg-[#0E3B2E] dark:text-[#C8F169]'
                                                : 'bg-muted text-muted-foreground',
                                        )}
                                    >
                                        {item.status}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
