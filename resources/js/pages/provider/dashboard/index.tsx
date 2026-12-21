import KeenIcon from '@/components/keen-icon';
import { EmptyStateInset } from '@/components/site/empty-state';
import AppLayout from '@/layouts/app-layout';
import { cn, copyTextToClipboard } from '@/lib/utils';
import { dashboard, qrPoster } from '@/routes/business';
import onboarding from '@/routes/onboarding';
import schedule from '@/routes/schedule';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { gooeyToast as toast } from 'goey-toast';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard().url,
    },
];

interface StatValue {
    value: number;
    /** Null when there is nothing to compare against yet. */
    change: number | null;
}

interface UpcomingAppointment {
    id: string;
    client: string;
    service: string;
    time: string;
    date: string;
    status: 'pending' | 'confirmed';
    href: string;
}

interface AttentionItem {
    type: string;
    count: number;
    label: string;
    description: string;
    href: string;
    action_label: string;
    tone: 'danger' | 'warning' | 'info';
}

interface RevenueDay {
    label: string;
    date: string;
    earned: number;
    booked: number;
    is_today: boolean;
}

interface DashboardProps {
    stats: {
        revenue: StatValue;
        bookings: StatValue;
        new_clients: StatValue;
        rating: StatValue;
    };
    upcomingAppointments: UpcomingAppointment[];
    needsAttention: AttentionItem[];
    is_verified?: boolean;
    verification_status?: {
        status: string;
        rejection_reason?: string | null;
        created_at: string;
    } | null;
    revenueThisWeek: RevenueDay[];
    today: { count: number; expected_revenue: number };
    booking_url: string | null;
}

const naira = (value: number) => `₦${Math.round(value).toLocaleString()}`;

const compactNaira = (value: number) =>
    `₦${new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(value)}`;

const appointmentStatusStyles: Record<UpcomingAppointment['status'], string> = {
    confirmed: 'bg-mint text-leaf dark:bg-forest dark:text-lime',
    pending:
        'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
};

const initials = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0])
        .join('')
        .toUpperCase();

const greeting = () => {
    const hour = new Date().getHours();

    if (hour < 12) {
        return 'Good morning';
    }

    return hour < 17 ? 'Good afternoon' : 'Good evening';
};

const attentionIcon: Record<string, string> = {
    urgent_bookings: 'timer',
    awaiting_confirmation: 'notification-on',
    pending_client_confirmation: 'time',
    payout_issues: 'credit-cart',
    verification_issue: 'shield-tick',
};

const toneStyles = {
    danger: 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300',
    warning:
        'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
    info: 'bg-mint text-leaf dark:bg-forest dark:text-lime',
} as const;

const cardClass =
    'rounded-[20px] border border-forest/10 bg-card dark:border-white/10';

function VerificationCard({
    status,
    rejectionReason,
}: {
    status?: string;
    rejectionReason?: string | null;
}) {
    const isPending = status === 'pending';
    const isRejected = status === 'rejected';

    const steps = [
        { label: 'Account', state: 'done' },
        { label: 'ID document', state: isPending ? 'done' : 'now' },
        { label: 'Review', state: isPending ? 'now' : 'todo' },
    ] as const;
    const currentStepIndex = steps.findIndex((step) => step.state === 'now');

    return (
        <section
            className={cn(
                cardClass,
                'flex flex-col gap-4 p-4 md:flex-row md:flex-wrap md:items-center md:gap-x-6 md:px-5 md:py-[18px]',
            )}
        >
            <div className="flex min-w-0 items-start gap-3 md:flex-[1_1_320px] md:items-center md:gap-3.5">
                <div className="hidden size-12 shrink-0 items-center justify-center rounded-[14px] bg-mint text-forest md:flex dark:bg-forest dark:text-lime">
                    <KeenIcon name="shield-tick" className="text-2xl" />
                </div>
                <div className="flex min-w-0 flex-col gap-1 md:gap-0.5">
                    <div className="flex flex-col items-start gap-1 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2">
                        <span className="font-[Sora] text-base font-semibold text-foreground">
                            {isPending
                                ? 'Verification under review'
                                : isRejected
                                  ? 'Verification needs attention'
                                  : 'Verify your business'}
                        </span>
                        <span className="rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-bold text-muted-foreground">
                            {isPending ? 'In review' : 'Profile limited'}
                        </span>
                    </div>
                    <span className="text-[13px] leading-snug text-muted-foreground">
                        {isPending
                            ? "We'll notify you once it's processed. You can keep taking bookings meanwhile."
                            : isRejected
                              ? rejectionReason ||
                                'Your last submission was rejected. Please resubmit a valid document.'
                              : 'Verified pros get the badge and show up higher in search. Takes about 2 minutes.'}
                    </span>
                    {currentStepIndex >= 0 && (
                        <span className="mt-1 flex items-center gap-1.5 text-xs font-semibold text-foreground md:hidden">
                            <span
                                className="size-2 rounded-full bg-lime ring-2 ring-lime/30"
                                aria-hidden="true"
                            />
                            Step {currentStepIndex + 1} of {steps.length} ·{' '}
                            {steps[currentStepIndex].label}
                        </span>
                    )}
                </div>
            </div>

            <ol className="hidden flex-wrap items-center gap-3 md:flex">
                {steps.map((step, index) => (
                    <li key={step.label} className="flex items-center gap-3">
                        {index > 0 && (
                            <span
                                className="h-0.5 w-[18px] bg-sage"
                                aria-hidden="true"
                            />
                        )}
                        <span
                            className={cn(
                                'flex items-center gap-2 text-[13px] font-semibold',
                                step.state === 'todo'
                                    ? 'text-muted-foreground'
                                    : 'text-foreground',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex size-[22px] items-center justify-center rounded-full text-[11px] font-bold',
                                    step.state === 'done' &&
                                        'bg-forest text-lime',
                                    step.state === 'now' &&
                                        'bg-lime text-forest',
                                    step.state === 'todo' &&
                                        'border-[1.5px] border-sage text-muted-foreground',
                                )}
                            >
                                {step.state === 'done' ? '✓' : ''}
                            </span>
                            {step.label}
                        </span>
                    </li>
                ))}
            </ol>

            {!isPending && (
                <Link
                    href={onboarding.verification()}
                    className="flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-forest px-[18px] text-sm font-semibold text-white transition-colors hover:bg-forest/90 md:w-auto dark:bg-lime dark:text-forest"
                >
                    {isRejected ? 'Resubmit' : 'Verify now'}
                    <KeenIcon name="arrow-right" className="text-base" />
                </Link>
            )}
        </section>
    );
}

function ChangeBadge({
    change,
    hasValue,
    suffix,
}: {
    change: number | null;
    hasValue: boolean;
    suffix: string;
}) {
    if (change === null) {
        return hasValue ? (
            <span className="shrink-0 rounded-full bg-lime/40 px-2.5 py-1 text-xs font-bold whitespace-nowrap text-forest dark:bg-lime/15 dark:text-lime">
                New
            </span>
        ) : null;
    }

    if (change === 0) {
        return (
            <span className="shrink-0 rounded-full bg-muted px-2.5 py-1 text-xs font-bold whitespace-nowrap text-muted-foreground">
                ±0
            </span>
        );
    }

    const isUp = change > 0;

    return (
        <span
            className={cn(
                'shrink-0 rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap',
                isUp
                    ? 'bg-mint text-leaf dark:bg-forest dark:text-lime'
                    : 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300',
            )}
        >
            {isUp ? '↑' : '↓'} {Math.abs(change)}
            {suffix}
        </span>
    );
}

function StatCard({
    icon,
    label,
    value,
    rawValue,
    change,
    changeSuffix = '%',
    footnote,
}: {
    icon: string;
    label: string;
    value: string;
    rawValue: number;
    change: number | null;
    changeSuffix?: string;
    footnote: string;
}) {
    return (
        <div
            className={cn(
                cardClass,
                'flex min-w-0 flex-col gap-3.5 p-4 md:p-5',
            )}
        >
            <div className="flex min-h-[26px] items-center justify-between gap-2">
                <span className="flex min-w-0 items-center gap-2 text-[13px] font-medium text-muted-foreground">
                    <span className="hidden size-8 shrink-0 items-center justify-center rounded-[10px] bg-mint text-forest sm:flex dark:bg-forest dark:text-lime">
                        <KeenIcon name={icon} className="text-base" />
                    </span>
                    {label}
                </span>
                <ChangeBadge
                    change={change}
                    hasValue={rawValue > 0}
                    suffix={changeSuffix}
                />
            </div>
            <span className="font-[Sora] text-[28px] leading-none font-bold tracking-[-0.02em] text-foreground">
                {value}
            </span>
            <span className="text-xs text-muted-foreground">{footnote}</span>
        </div>
    );
}

export default function Index({
    stats,
    upcomingAppointments,
    needsAttention,
    is_verified,
    verification_status,
    revenueThisWeek = [],
    today = { count: 0, expected_revenue: 0 },
    booking_url,
}: DashboardProps) {
    const { auth } = usePage<SharedData>().props;
    const [copied, setCopied] = useState(false);

    const firstName = auth.user.name.split(' ')[0];
    const todayLabel = new Date().toLocaleDateString('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
    const nextAppointment = upcomingAppointments[0];
    const attentionItems = needsAttention.filter(
        (item) => item.type !== 'verification_issue',
    );
    const weekEarned = revenueThisWeek.reduce(
        (total, day) => total + day.earned,
        0,
    );
    const weekBooked = revenueThisWeek.reduce(
        (total, day) => total + day.booked,
        0,
    );
    const weekMax = Math.max(
        ...revenueThisWeek.map((day) => day.earned + day.booked),
        1,
    );
    const weekIsEmpty = weekEarned + weekBooked === 0;
    const whatsappShareUrl = booking_url
        ? `https://wa.me/?text=${encodeURIComponent(`Book me on Proxideck: ${booking_url}`)}`
        : null;

    const copyBookingLink = async () => {
        if (!booking_url) {
            return;
        }

        if (await copyTextToClipboard(booking_url)) {
            setCopied(true);
            toast.success('Booking link copied', {
                description: 'Paste it in WhatsApp, Instagram or your site.',
            });
            setTimeout(() => setCopied(false), 2000);

            return;
        }

        toast.error("Couldn't copy the link", {
            description: 'Select the link and copy it yourself.',
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Provider Dashboard" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <header className="flex flex-col gap-1">
                    <div className="flex flex-col gap-1">
                        <span className="text-[13px] text-muted-foreground">
                            {todayLabel}
                        </span>
                        <h1 className="font-[Sora] text-[28px] font-bold tracking-[-0.02em] text-foreground">
                            {greeting()}, {firstName}
                        </h1>
                    </div>
                </header>

                {!is_verified && (
                    <VerificationCard
                        status={verification_status?.status}
                        rejectionReason={verification_status?.rejection_reason}
                    />
                )}

                {/* Today hero */}
                <section className="relative flex min-h-[200px] flex-wrap items-end justify-between gap-6 overflow-hidden rounded-3xl bg-forest p-7">
                    <img
                        src="/brand/banners/proxideck-banner-general-dark.svg"
                        alt=""
                        className="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-90"
                    />
                    <div className="relative flex flex-[1_1_320px] flex-col gap-2.5">
                        <span className="self-start rounded-full border border-lime/35 bg-lime/15 px-3 py-1.5 text-xs font-bold text-lime">
                            Today
                        </span>
                        <h2 className="font-[Sora] text-[32px] leading-[1.15] font-bold tracking-[-0.02em] text-white">
                            {today.count > 0 ? (
                                <>
                                    You have{' '}
                                    <span className="text-lime">
                                        {today.count}{' '}
                                        {today.count === 1
                                            ? 'appointment'
                                            : 'appointments'}
                                    </span>{' '}
                                    today
                                </>
                            ) : (
                                <>
                                    No appointments{' '}
                                    <span className="text-lime">today</span>
                                </>
                            )}
                        </h2>
                        <span className="text-sm text-white/80">
                            {today.count > 0
                                ? `${naira(today.expected_revenue)} from today's bookings, paid at the visit`
                                : 'Share your booking link to fill your calendar.'}
                        </span>
                    </div>

                    {nextAppointment && (
                        <Link
                            href={nextAppointment.href}
                            className="group relative flex flex-[0_1_360px] items-center gap-3.5 rounded-[18px] bg-card p-4 shadow-[0_20px_50px_rgba(0,0,0,0.3)] transition-transform hover:-translate-y-0.5"
                            prefetch
                        >
                            <div className="flex size-[58px] shrink-0 flex-col items-center justify-center rounded-[14px] bg-lime text-forest">
                                <span className="font-[Sora] text-base leading-none font-bold">
                                    {nextAppointment.time.split(' ')[0]}
                                </span>
                                <span className="text-[11px] font-bold">
                                    {nextAppointment.time.split(' ')[1]}
                                </span>
                            </div>
                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span className="text-xs font-bold text-leaf dark:text-lime">
                                    Up next · {nextAppointment.date}
                                    {nextAppointment.status === 'pending' &&
                                        ' · needs confirming'}
                                </span>
                                <span className="truncate text-[15px] font-bold text-foreground">
                                    {nextAppointment.client}
                                </span>
                                <span className="truncate text-[13px] text-muted-foreground">
                                    {nextAppointment.service}
                                </span>
                            </div>
                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-forest text-white transition-transform group-hover:translate-x-0.5 dark:bg-lime dark:text-forest">
                                <KeenIcon
                                    name="arrow-right"
                                    className="text-lg"
                                />
                            </span>
                        </Link>
                    )}
                </section>

                {/* Stats */}
                <div className="grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                    <StatCard
                        icon="receipt-square"
                        label="Revenue"
                        value={naira(stats.revenue.value)}
                        rawValue={stats.revenue.value}
                        change={stats.revenue.change}
                        footnote="Completed visits · vs same time last month"
                    />
                    <StatCard
                        icon="electronic-clock"
                        label="Bookings"
                        value={stats.bookings.value.toLocaleString()}
                        rawValue={stats.bookings.value}
                        change={stats.bookings.change}
                        footnote="Received this month · vs same time last month"
                    />
                    <StatCard
                        icon="people"
                        label="New clients"
                        value={stats.new_clients.value.toLocaleString()}
                        rawValue={stats.new_clients.value}
                        change={stats.new_clients.change}
                        footnote="First booking with you · vs same time last month"
                    />
                    <StatCard
                        icon="star"
                        label="Rating"
                        value={
                            stats.rating.value > 0
                                ? stats.rating.value.toFixed(1)
                                : '—'
                        }
                        rawValue={stats.rating.value}
                        change={stats.rating.change}
                        changeSuffix=""
                        footnote={
                            stats.rating.value > 0
                                ? 'All-time average · change this month'
                                : 'No reviews yet'
                        }
                    />
                </div>

                {/* Appointments + attention */}
                <div className="grid items-stretch gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <section
                        className={cn(
                            cardClass,
                            'flex min-w-0 flex-col px-6 pt-[22px] pb-2.5',
                        )}
                    >
                        <div className="flex items-center justify-between gap-3 pb-2">
                            <h3 className="font-[Sora] text-lg font-semibold text-foreground">
                                Upcoming appointments
                            </h3>
                            <Link
                                href={schedule.appointments.index()}
                                className="text-[13px] font-bold text-forest dark:text-lime"
                                prefetch
                            >
                                View all →
                            </Link>
                        </div>

                        {upcomingAppointments.length === 0 ? (
                            <EmptyStateInset
                                className="flex-1 py-8"
                                title="No upcoming appointments"
                                description="New and confirmed bookings will show up here."
                            />
                        ) : (
                            <ul>
                                {upcomingAppointments.map(
                                    (appointment, index) => (
                                        <li
                                            key={appointment.id}
                                            className="border-t border-forest/[0.07] first:border-t-0 dark:border-white/10"
                                        >
                                            <Link
                                                href={appointment.href}
                                                className="-mx-3 flex items-center gap-4 rounded-xl px-3 py-3.5 transition-colors hover:bg-paper dark:hover:bg-white/[0.04]"
                                                prefetch
                                            >
                                                <div className="flex w-[72px] shrink-0 flex-col">
                                                    <span className="font-[Sora] text-base font-bold text-foreground">
                                                        {appointment.time}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {appointment.date}
                                                    </span>
                                                </div>
                                                <span
                                                    className={cn(
                                                        'w-[3px] self-stretch rounded-full',
                                                        index === 0
                                                            ? 'bg-lime'
                                                            : 'bg-sage',
                                                    )}
                                                    aria-hidden="true"
                                                />
                                                <div className="flex size-10 shrink-0 items-center justify-center rounded-full bg-mint text-[13px] font-bold text-forest dark:bg-forest dark:text-lime">
                                                    {initials(
                                                        appointment.client,
                                                    )}
                                                </div>
                                                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                                    <span className="truncate text-[15px] font-bold text-foreground">
                                                        {appointment.client}
                                                    </span>
                                                    <span className="truncate text-[13px] text-muted-foreground">
                                                        {appointment.service}
                                                    </span>
                                                </div>
                                                <span
                                                    className={cn(
                                                        'shrink-0 rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap',
                                                        appointmentStatusStyles[
                                                            appointment.status
                                                        ],
                                                    )}
                                                >
                                                    {appointment.status ===
                                                    'pending'
                                                        ? 'Needs confirming'
                                                        : 'Confirmed'}
                                                </span>
                                            </Link>
                                        </li>
                                    ),
                                )}
                            </ul>
                        )}
                    </section>

                    <section
                        className={cn(
                            cardClass,
                            'flex min-w-0 flex-col gap-3 p-[22px]',
                        )}
                    >
                        <h3 className="font-[Sora] text-lg font-semibold text-foreground">
                            Needs attention
                        </h3>

                        {attentionItems.length === 0 ? (
                            <EmptyStateInset
                                illustration="notifications"
                                className="flex-1 py-8"
                                title="You're all caught up"
                                description="Nothing needs your decision right now."
                            />
                        ) : (
                            attentionItems.map((item) => (
                                <div
                                    key={item.type}
                                    className="flex items-start gap-3 rounded-[14px] border border-forest/[0.07] bg-paper p-3.5 dark:border-white/10 dark:bg-white/[0.03]"
                                >
                                    <div
                                        className={cn(
                                            'flex size-9 shrink-0 items-center justify-center rounded-[10px]',
                                            toneStyles[item.tone],
                                        )}
                                    >
                                        <KeenIcon
                                            name={
                                                attentionIcon[item.type] ??
                                                'information-2'
                                            }
                                            className="text-lg"
                                        />
                                    </div>
                                    <div className="flex flex-1 flex-col gap-0.5">
                                        <span className="text-sm font-bold text-foreground">
                                            {item.count} · {item.label}
                                        </span>
                                        <span className="text-xs leading-[1.45] text-muted-foreground">
                                            {item.description}
                                        </span>
                                        <Link
                                            href={item.href}
                                            className="mt-1.5 text-[13px] font-bold text-forest dark:text-lime"
                                            prefetch
                                        >
                                            {item.action_label} →
                                        </Link>
                                    </div>
                                </div>
                            ))
                        )}
                    </section>
                </div>

                {/* Revenue + booking link */}
                <div className="grid items-stretch gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <section
                        className={cn(
                            cardClass,
                            'flex min-w-0 flex-col gap-[18px] px-6 py-[22px]',
                        )}
                    >
                        <div className="flex flex-wrap items-end justify-between gap-3">
                            <div className="flex flex-col gap-1">
                                <h3 className="font-[Sora] text-lg font-semibold text-foreground">
                                    Revenue this week
                                </h3>
                                <span className="font-[Sora] text-[26px] leading-none font-bold text-forest dark:text-lime">
                                    {naira(weekEarned)}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {weekBooked > 0
                                        ? `Earned so far · ${naira(weekBooked)} more booked`
                                        : 'Earned so far'}
                                </span>
                            </div>
                            <div className="flex items-center gap-4 text-xs text-muted-foreground">
                                <span className="flex items-center gap-1.5">
                                    <span className="size-2.5 rounded-[3px] bg-forest dark:bg-lime" />
                                    Earned
                                </span>
                                <span className="flex items-center gap-1.5">
                                    <span className="size-2.5 rounded-[3px] bg-sage/60 dark:bg-white/20" />
                                    Booked
                                </span>
                            </div>
                        </div>

                        {weekIsEmpty ? (
                            <EmptyStateInset
                                className="flex-1 py-8"
                                title="No bookings this week yet"
                                description="Share your booking link and revenue will show up here."
                            />
                        ) : (
                            <div className="flex h-[190px] items-end gap-3.5">
                                {revenueThisWeek.map((day) => {
                                    const dayTotal = day.earned + day.booked;

                                    return (
                                        <div
                                            key={day.date}
                                            className="flex h-full flex-1 flex-col items-center justify-end gap-2"
                                            aria-label={`${day.label}: ${naira(day.earned)} earned, ${naira(day.booked)} booked`}
                                        >
                                            <span
                                                className={cn(
                                                    'text-[11px] font-semibold text-muted-foreground',
                                                    dayTotal === 0 &&
                                                        'invisible',
                                                )}
                                            >
                                                {compactNaira(dayTotal)}
                                            </span>
                                            <div
                                                className="flex w-full max-w-10 flex-col justify-end overflow-hidden rounded-[10px] bg-muted/60"
                                                style={{
                                                    height: `${Math.max((dayTotal / weekMax) * 100, 4)}%`,
                                                }}
                                            >
                                                {day.booked > 0 && (
                                                    <div
                                                        className="w-full bg-sage/60 dark:bg-white/20"
                                                        style={{
                                                            height: `${(day.booked / dayTotal) * 100}%`,
                                                        }}
                                                    />
                                                )}
                                                {day.earned > 0 && (
                                                    <div
                                                        className="w-full bg-forest dark:bg-lime"
                                                        style={{
                                                            height: `${(day.earned / dayTotal) * 100}%`,
                                                        }}
                                                    />
                                                )}
                                            </div>
                                            <span
                                                className={cn(
                                                    'rounded-full px-1.5 text-xs text-muted-foreground',
                                                    day.is_today &&
                                                        'bg-lime font-bold text-forest',
                                                )}
                                            >
                                                {day.label}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </section>

                    {booking_url && (
                        <section className="flex min-w-0 flex-col gap-3 rounded-[20px] bg-lime p-[22px] dark:bg-forest">
                            <div className="flex size-10 items-center justify-center rounded-xl bg-forest text-lime dark:bg-lime dark:text-forest">
                                <KeenIcon name="fasten" className="text-xl" />
                            </div>
                            <h3 className="font-[Sora] text-xl leading-tight font-bold text-forest dark:text-white">
                                Share your booking link
                            </h3>
                            <p className="text-sm leading-normal text-forest/80 dark:text-white/75">
                                Clients book you directly — on WhatsApp,
                                Instagram or your site.
                            </p>
                            <div className="mt-auto flex items-center gap-2 rounded-xl bg-white py-1.5 pr-1.5 pl-3.5">
                                <span className="min-w-0 flex-1 truncate text-[13px] font-semibold text-ink select-all">
                                    {booking_url.replace(/^https?:\/\//, '')}
                                </span>
                                <button
                                    type="button"
                                    onClick={copyBookingLink}
                                    className="flex h-9 items-center gap-1.5 rounded-[9px] bg-forest px-3 text-[13px] font-bold text-white transition-colors hover:bg-forest/90"
                                >
                                    <KeenIcon name="copy" className="text-sm" />
                                    {copied ? 'Copied' : 'Copy'}
                                </button>
                            </div>
                            {whatsappShareUrl && (
                                <a
                                    href={whatsappShareUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="flex h-10 items-center justify-center gap-2 rounded-xl border border-forest/20 text-[13px] font-bold text-forest transition-colors hover:bg-forest/5 dark:border-white/20 dark:text-white dark:hover:bg-white/5"
                                >
                                    <KeenIcon
                                        name="whatsapp"
                                        className="text-base"
                                    />
                                    Share on WhatsApp
                                </a>
                            )}
                            <Link
                                href={qrPoster()}
                                className="flex h-10 items-center justify-center gap-2 rounded-xl bg-forest text-[13px] font-bold text-white transition-colors hover:bg-forest/90 dark:bg-lime dark:text-forest"
                            >
                                <KeenIcon
                                    name="scan-barcode"
                                    className="text-base"
                                />
                                Print a QR poster for your shop
                            </Link>
                        </section>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
