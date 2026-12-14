import KeenIcon from '@/components/keen-icon';
import { EmptyStateInset } from '@/components/site/empty-state';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import business from '@/routes/business';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { useState } from 'react';
import { PeakHoursChart, RevenueChart } from './components/analytics-charts';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: business.dashboard().url,
    },
    {
        title: 'Analytics',
        href: business.analytics().url,
    },
];

interface RevenueData {
    label: string;
    value: number;
}

interface TopService {
    name: string;
    bookings: number;
    revenue: number;
}

interface PeakHour {
    hour: number;
    display: string;
    bookings: number;
}

interface GeographicData {
    location: string;
    bookings: number;
}

interface SentimentBucket {
    count: number;
    share: number;
}

interface AnalyticsProps {
    range: string;
    revenueData: RevenueData[];
    topServices: TopService[];
    peakHours: PeakHour[];
    bookingOutcomes: {
        received: number;
        confirmed: number;
        completed: number;
        cancelled: number;
    };
    retentionMetrics: {
        unique_clients: number;
        returning_clients: number;
        retention_rate: number;
        repeat_bookings: number;
    };
    sentimentData: {
        total: number;
        average_rating: number;
        positive: SentimentBucket;
        neutral: SentimentBucket;
        negative: SentimentBucket;
    };
    geographicData: GeographicData[];
    metrics: {
        revenue: number;
        revenueChange: number | null;
        bookings: number;
        bookingsChange: number | null;
        cancelRate: number;
        cancelRateChange: number | null;
    };
}

export default function Analytics({
    range,
    revenueData,
    topServices,
    peakHours,
    bookingOutcomes,
    retentionMetrics,
    sentimentData,
    geographicData,
    metrics,
}: AnalyticsProps) {
    const [selectedRange, setSelectedRange] = useState(range);

    const handleRangeChange = (newRange: string) => {
        setSelectedRange(newRange);
        router.get(
            business.analytics().url,
            { range: newRange },
            { preserveState: true, preserveScroll: true },
        );
    };

    const card =
        'rounded-[20px] border border-forest/10 bg-card dark:border-white/10';
    const periodLabel =
        selectedRange === 'this_week'
            ? 'last week'
            : selectedRange === 'this_month'
              ? 'last month'
              : 'last year';
    const totalServiceBookings =
        topServices.reduce((sum, service) => sum + service.bookings, 0) || 1;
    const busiest = peakHours.reduce<PeakHour | null>(
        (top, hour) => (!top || hour.bookings > top.bookings ? hour : top),
        null,
    );
    const hasPeakData = Boolean(busiest && busiest.bookings > 0);
    const visibleHours = (() => {
        const booked = peakHours.filter((hour) => hour.bookings > 0);

        if (booked.length === 0) {
            return peakHours;
        }

        let first = Math.max(booked[0].hour - 1, 0);
        let last = Math.min(booked[booked.length - 1].hour + 1, 23);

        while (last - first < 7) {
            first = Math.max(first - 1, 0);
            last = Math.min(last + 1, 23);
        }

        return peakHours.filter(
            (hour) => hour.hour >= first && hour.hour <= last,
        );
    })();
    const maxGeo = Math.max(...geographicData.map((item) => item.bookings), 1);
    const hasRevenue = revenueData.some((point) => point.value > 0);

    const kpis: {
        icon: string;
        label: string;
        value: string;
        change: number | null;
        suffix: string;
        goodWhenUp: boolean;
        note: string;
        hasValue: boolean;
    }[] = [
        {
            icon: 'receipt-square',
            label: 'Revenue',
            value: naira(metrics.revenue),
            change: metrics.revenueChange,
            suffix: '%',
            goodWhenUp: true,
            note: `Completed visits · vs ${periodLabel}`,
            hasValue: metrics.revenue > 0,
        },
        {
            icon: 'electronic-clock',
            label: 'Bookings',
            value: metrics.bookings.toLocaleString(),
            change: metrics.bookingsChange,
            suffix: '%',
            goodWhenUp: true,
            note: `Not cancelled · vs ${periodLabel}`,
            hasValue: metrics.bookings > 0,
        },
        {
            icon: 'cross-circle',
            label: 'Cancelled',
            value: `${metrics.cancelRate}%`,
            change: metrics.cancelRateChange,
            suffix: ' pts',
            goodWhenUp: false,
            note: 'Of all bookings · lower is better',
            hasValue: false,
        },
        {
            icon: 'star',
            label: 'Rating',
            value: sentimentData.average_rating
                ? sentimentData.average_rating.toFixed(1)
                : '—',
            change: null,
            suffix: '',
            goodWhenUp: true,
            note: `From ${sentimentData.total} review${sentimentData.total === 1 ? '' : 's'}`,
            hasValue: false,
        },
    ];

    const outcomes = [
        {
            label: 'Received',
            value: bookingOutcomes.received,
            color: 'bg-sage/70 dark:bg-white/20',
        },
        {
            label: 'Confirmed',
            value: bookingOutcomes.confirmed,
            color: 'bg-leaf dark:bg-lime/70',
        },
        {
            label: 'Completed',
            value: bookingOutcomes.completed,
            color: 'bg-forest dark:bg-lime',
        },
        {
            label: 'Cancelled',
            value: bookingOutcomes.cancelled,
            color: 'bg-red-300 dark:bg-red-400/70',
        },
    ];
    const outcomeMax = Math.max(bookingOutcomes.received, 1);

    const sentiment = [
        {
            label: 'Positive',
            hint: '4–5 stars',
            ...sentimentData.positive,
            color: 'bg-forest dark:bg-lime',
        },
        {
            label: 'Neutral',
            hint: '3 stars',
            ...sentimentData.neutral,
            color: 'bg-lime dark:bg-lime/50',
        },
        {
            label: 'Negative',
            hint: '1–2 stars',
            ...sentimentData.negative,
            color: 'bg-red-300',
        },
    ];

    const ringRadius = 48;
    const ringCircumference = 2 * Math.PI * ringRadius;
    const retention = Math.min(
        Math.max(retentionMetrics.retention_rate, 0),
        100,
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Analytics" />

            <div className="flex flex-col gap-5 p-4 md:gap-[22px] md:p-6">
                <header className="flex flex-wrap items-end gap-3">
                    <div className="flex flex-[1_1_300px] flex-col gap-1">
                        <h1 className="font-[Sora] text-[28px] font-bold tracking-[-0.02em] text-foreground">
                            Analytics
                        </h1>
                        <span className="text-sm text-muted-foreground">
                            How your business is doing, and where to grow next.
                        </span>
                    </div>
                    <div
                        role="tablist"
                        aria-label="Date range"
                        className="grid w-full grid-cols-3 gap-1 rounded-xl border border-forest/10 bg-card p-1 sm:flex sm:w-auto dark:border-white/10"
                    >
                        {[
                            { value: 'this_week', label: 'This week' },
                            { value: 'this_month', label: 'This month' },
                            { value: 'this_year', label: 'This year' },
                        ].map((option) => (
                            <button
                                key={option.value}
                                type="button"
                                role="tab"
                                aria-selected={selectedRange === option.value}
                                onClick={() => handleRangeChange(option.value)}
                                className={cn(
                                    'h-10 rounded-[9px] px-3.5 text-sm font-bold whitespace-nowrap transition-colors',
                                    selectedRange === option.value
                                        ? 'bg-forest text-white dark:bg-lime dark:text-forest'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                {option.label}
                            </button>
                        ))}
                    </div>
                </header>

                {/* KPIs */}
                <div className="grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                    {kpis.map((kpi) => (
                        <div
                            key={kpi.label}
                            className={cn(
                                card,
                                'flex min-w-0 flex-col gap-3 p-4 md:p-5',
                            )}
                        >
                            <div className="flex min-h-[26px] items-center justify-between gap-2">
                                <span className="flex min-w-0 items-center gap-2 text-[13px] font-medium text-muted-foreground">
                                    <span className="hidden size-8 shrink-0 items-center justify-center rounded-[10px] bg-mint text-forest sm:flex dark:bg-forest dark:text-lime">
                                        <KeenIcon
                                            name={kpi.icon}
                                            className="text-base"
                                        />
                                    </span>
                                    {kpi.label}
                                </span>
                                <ChangeBadge
                                    change={kpi.change}
                                    suffix={kpi.suffix}
                                    goodWhenUp={kpi.goodWhenUp}
                                    hasValue={kpi.hasValue}
                                />
                            </div>
                            <span className="truncate font-[Sora] text-[24px] leading-none font-bold tracking-[-0.02em] text-foreground md:text-[28px]">
                                {kpi.value}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {kpi.note}
                            </span>
                        </div>
                    ))}
                </div>

                {/* Revenue + outcomes */}
                <div className="grid items-stretch gap-5 md:gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <section
                        className={cn(
                            card,
                            'flex min-w-0 flex-col gap-4 p-4 md:px-6 md:py-[22px]',
                        )}
                    >
                        <div className="flex flex-col gap-1">
                            <h2 className="font-[Sora] text-lg font-semibold text-foreground">
                                Revenue over time
                            </h2>
                            <span className="text-xs text-muted-foreground">
                                Money from completed visits
                            </span>
                        </div>
                        {hasRevenue ? (
                            <RevenueChart data={revenueData} />
                        ) : (
                            <EmptyStateInset
                                className="min-h-[220px] justify-center"
                                title="No completed visits yet"
                                description="Revenue shows up here once you mark visits as done."
                            />
                        )}
                    </section>

                    <section
                        className={cn(
                            card,
                            'flex min-w-0 flex-col gap-3.5 p-4 md:p-[22px]',
                        )}
                    >
                        <div className="flex flex-col gap-1">
                            <h2 className="font-[Sora] text-lg font-semibold text-foreground">
                                How bookings turned out
                            </h2>
                            <span className="text-xs text-muted-foreground">
                                Bookings in this period, by where they ended up
                            </span>
                        </div>
                        {outcomes.map((step) => (
                            <div
                                key={step.label}
                                className="flex flex-col gap-1.5"
                            >
                                <div className="flex justify-between text-[13px]">
                                    <span className="font-bold text-foreground">
                                        {step.label}
                                    </span>
                                    <span className="text-muted-foreground">
                                        <b className="text-foreground">
                                            {step.value.toLocaleString()}
                                        </b>
                                        {step.label !== 'Received' &&
                                            bookingOutcomes.received > 0 &&
                                            ` · ${Math.round((step.value / bookingOutcomes.received) * 100)}%`}
                                    </span>
                                </div>
                                <div className="h-2.5 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className={cn(
                                            'h-full rounded-full',
                                            step.color,
                                        )}
                                        style={{
                                            width: `${(step.value / outcomeMax) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>
                        ))}
                    </section>
                </div>

                {/* Top services + peak hours */}
                <div className="grid items-stretch gap-5 md:gap-6 lg:grid-cols-2">
                    <section
                        className={cn(
                            card,
                            'flex min-w-0 flex-col gap-1 p-4 md:p-[22px]',
                        )}
                    >
                        <div className="flex items-center justify-between pb-1.5">
                            <h2 className="font-[Sora] text-lg font-semibold text-foreground">
                                Top services
                            </h2>
                            <Link
                                href={business.services()}
                                className="text-[13px] font-bold text-forest dark:text-lime"
                                prefetch
                            >
                                All services →
                            </Link>
                        </div>
                        {topServices.length === 0 ? (
                            <EmptyStateInset
                                borderTop
                                illustration="reviews"
                                className="min-h-[200px] justify-center"
                                title="No service data yet"
                                description="When clients book you in this period, your best-performing services show up here."
                            />
                        ) : (
                            topServices.map((service) => {
                                const share = Math.round(
                                    (service.bookings / totalServiceBookings) *
                                        100,
                                );

                                return (
                                    <div
                                        key={service.name}
                                        className="flex flex-col gap-1.5 border-t border-forest/[0.07] py-2.5 dark:border-white/10"
                                    >
                                        <div className="flex justify-between gap-2.5">
                                            <span className="truncate text-sm font-bold text-foreground">
                                                {service.name}
                                            </span>
                                            <span className="font-[Sora] text-sm font-bold whitespace-nowrap text-forest dark:text-lime">
                                                {naira(service.revenue)}
                                                <span className="ml-1 font-sans text-xs font-medium text-muted-foreground">
                                                    earned
                                                </span>
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2.5">
                                            <div className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-forest dark:bg-lime"
                                                    style={{
                                                        width: `${share}%`,
                                                    }}
                                                />
                                            </div>
                                            <span className="shrink-0 text-right text-xs whitespace-nowrap text-muted-foreground">
                                                {service.bookings}{' '}
                                                {service.bookings === 1
                                                    ? 'booking'
                                                    : 'bookings'}{' '}
                                                · {share}%
                                            </span>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </section>

                    <section
                        className={cn(
                            card,
                            'flex min-w-0 flex-col gap-3.5 p-4 md:p-[22px]',
                        )}
                    >
                        <div className="flex flex-col gap-0.5">
                            <h2 className="font-[Sora] text-lg font-semibold text-foreground">
                                Busiest hours
                            </h2>
                            {hasPeakData && busiest && (
                                <span className="text-[13px] text-muted-foreground">
                                    Most bookings start at{' '}
                                    <b className="text-foreground">
                                        {busiest.display}
                                    </b>
                                </span>
                            )}
                        </div>
                        {hasPeakData && busiest ? (
                            <PeakHoursChart
                                data={visibleHours}
                                busiestHour={busiest.hour}
                            />
                        ) : (
                            <EmptyStateInset
                                className="min-h-[190px] justify-center"
                                title="No bookings in this period yet"
                                description="Your busiest times show up once clients book."
                            />
                        )}
                    </section>
                </div>

                {/* Loyalty, sentiment, geography */}
                <div className="grid items-stretch gap-5 md:gap-6 lg:grid-cols-3">
                    <section
                        className={cn(
                            card,
                            'flex min-w-0 flex-col gap-3.5 p-4 md:p-[22px]',
                        )}
                    >
                        <h2 className="font-[Sora] text-lg font-semibold text-foreground">
                            Client loyalty
                        </h2>
                        <div className="flex items-center gap-5">
                            <svg
                                width="112"
                                height="112"
                                viewBox="0 0 128 128"
                                role="img"
                                aria-label={`${retention}% of clients come back`}
                                className="shrink-0"
                            >
                                <circle
                                    cx="64"
                                    cy="64"
                                    r={ringRadius}
                                    fill="none"
                                    strokeWidth="16"
                                    className="stroke-muted"
                                />
                                {retention > 0 && (
                                    <circle
                                        cx="64"
                                        cy="64"
                                        r={ringRadius}
                                        fill="none"
                                        strokeWidth="16"
                                        strokeLinecap="round"
                                        strokeDasharray={`${(ringCircumference * retention) / 100} ${ringCircumference}`}
                                        transform="rotate(-90 64 64)"
                                        className="stroke-forest dark:stroke-lime"
                                    />
                                )}
                                <text
                                    x="64"
                                    y="62"
                                    textAnchor="middle"
                                    className="fill-foreground font-[Sora] text-2xl font-bold"
                                >
                                    {Math.round(retention)}%
                                </text>
                                <text
                                    x="64"
                                    y="80"
                                    textAnchor="middle"
                                    className="fill-muted-foreground text-[11px]"
                                >
                                    come back
                                </text>
                            </svg>
                            <div className="flex flex-col gap-2.5">
                                {[
                                    {
                                        value: retentionMetrics.unique_clients,
                                        label: 'clients',
                                    },
                                    {
                                        value: retentionMetrics.returning_clients,
                                        label: 'booked more than once',
                                    },
                                    {
                                        value: retentionMetrics.repeat_bookings,
                                        label: 'repeat bookings',
                                    },
                                ].map((item) => (
                                    <div
                                        key={item.label}
                                        className="flex flex-col"
                                    >
                                        <span className="font-[Sora] text-xl leading-tight font-bold text-foreground">
                                            {item.value.toLocaleString()}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {item.label}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </section>

                    <section
                        className={cn(
                            card,
                            'flex min-w-0 flex-col gap-3.5 p-4 md:p-[22px]',
                        )}
                    >
                        <h2 className="font-[Sora] text-lg font-semibold text-foreground">
                            What clients say
                        </h2>
                        {sentimentData.total === 0 ? (
                            <EmptyStateInset
                                illustration="reviews"
                                className="min-h-[180px] justify-center"
                                title="No reviews in this period"
                                description="Ratings show up here once clients review their visits."
                            />
                        ) : (
                            <>
                                <div className="flex items-center gap-3">
                                    <span className="font-[Sora] text-[40px] leading-none font-bold text-forest dark:text-lime">
                                        {sentimentData.average_rating.toFixed(
                                            1,
                                        )}
                                    </span>
                                    <div className="flex flex-col gap-1">
                                        <div
                                            className="flex gap-0.5"
                                            aria-label={`${sentimentData.average_rating} out of 5 stars`}
                                        >
                                            {Array.from({ length: 5 }).map(
                                                (_, index) => (
                                                    <Star
                                                        key={index}
                                                        aria-hidden
                                                        className={cn(
                                                            'size-4',
                                                            index <
                                                                Math.round(
                                                                    sentimentData.average_rating,
                                                                )
                                                                ? 'fill-amber-400 text-amber-400'
                                                                : 'fill-muted text-muted-foreground/40',
                                                        )}
                                                    />
                                                ),
                                            )}
                                        </div>
                                        <span className="text-xs text-muted-foreground">
                                            {sentimentData.total} review
                                            {sentimentData.total === 1
                                                ? ''
                                                : 's'}
                                        </span>
                                    </div>
                                </div>
                                <div className="flex h-2.5 gap-[3px] overflow-hidden rounded-full bg-muted">
                                    {sentiment.map((item) =>
                                        item.count > 0 ? (
                                            <div
                                                key={item.label}
                                                className={item.color}
                                                style={{
                                                    width: `${item.share}%`,
                                                }}
                                            />
                                        ) : null,
                                    )}
                                </div>
                                <div className="flex flex-col gap-2 text-[13px]">
                                    {sentiment.map((item) => (
                                        <div
                                            key={item.label}
                                            className="flex items-center justify-between gap-2 text-foreground"
                                        >
                                            <span className="flex items-center gap-2">
                                                <span
                                                    className={cn(
                                                        'size-2.5 rounded-[3px]',
                                                        item.color,
                                                    )}
                                                />
                                                {item.label}
                                                <span className="text-xs text-muted-foreground">
                                                    {item.hint}
                                                </span>
                                            </span>
                                            <span>
                                                <b>{item.count}</b>
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {item.share}%
                                                </span>
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </>
                        )}
                    </section>

                    <section
                        className={cn(
                            card,
                            'flex min-w-0 flex-col gap-1 p-4 md:p-[22px]',
                        )}
                    >
                        <h2 className="mb-1.5 font-[Sora] text-lg font-semibold text-foreground">
                            Where you work
                        </h2>
                        {geographicData.length === 0 ? (
                            <EmptyStateInset
                                borderTop
                                illustration="search"
                                className="min-h-[180px] justify-center"
                                title="No home visits yet"
                                description="Areas show up here when clients book you to come to them."
                            />
                        ) : (
                            geographicData.map((item) => (
                                <div
                                    key={item.location}
                                    className="flex items-center gap-3 border-t border-forest/[0.07] py-2.5 dark:border-white/10"
                                >
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-mint text-forest dark:bg-forest dark:text-lime">
                                        <KeenIcon
                                            name="geolocation"
                                            className="text-lg"
                                        />
                                    </div>
                                    <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                        <div className="flex justify-between gap-2">
                                            <span className="truncate text-sm font-bold text-foreground">
                                                {item.location}
                                            </span>
                                            <span className="text-[13px] whitespace-nowrap text-muted-foreground">
                                                {item.bookings}{' '}
                                                {item.bookings === 1
                                                    ? 'visit'
                                                    : 'visits'}
                                            </span>
                                        </div>
                                        <div className="h-1.5 rounded-full bg-muted">
                                            <div
                                                className="h-full rounded-full bg-leaf dark:bg-lime"
                                                style={{
                                                    width: `${(item.bookings / maxGeo) * 100}%`,
                                                }}
                                            />
                                        </div>
                                    </div>
                                </div>
                            ))
                        )}
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}

const naira = (value: number) => `₦${Math.round(value).toLocaleString()}`;

function ChangeBadge({
    change,
    suffix,
    goodWhenUp,
    hasValue,
}: {
    change: number | null;
    suffix: string;
    goodWhenUp: boolean;
    hasValue: boolean;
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

    const isGood = goodWhenUp ? change > 0 : change < 0;

    return (
        <span
            className={cn(
                'shrink-0 rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap',
                isGood
                    ? 'bg-mint text-leaf dark:bg-forest dark:text-lime'
                    : 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300',
            )}
        >
            {change > 0 ? '↑' : '↓'} {Math.abs(change)}
            {suffix}
        </span>
    );
}
