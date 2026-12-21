import KiroChat from '@/components/kiro/kiro-chat';
import { ContourLines } from '@/components/site/contour-lines';
import { ProviderCard } from '@/components/site/provider-card';
import { SiteNav } from '@/components/site/site-nav';
import { StackSheet } from '@/components/site/stack-sheet';
import GuestLayout from '@/layouts/guest-layout';
import { cn } from '@/lib/utils';
import { becomeProvider } from '@/routes';
import explore from '@/routes/explore';
import { type Provider, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Check,
    Droplet,
    Flower2,
    Lock,
    Palette,
    Scissors,
    Sparkles,
    Star,
    Store,
    type LucideIcon,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';

interface PricingPlan {
    id: string;
    name: string;
    price: number;
    duration_days: number;
    description?: string | null;
    features: string[];
}

interface WelcomeProps {
    featuredProviders: Provider[];
    plans: PricingPlan[];
    trialDays: number;
}

const onlinePaymentPerk = {
    title: 'Pay by card or transfer',
    text: 'held until your appointment',
};
const inPersonPerk = {
    title: 'Pay at your visit',
    text: 'nothing to pay when you book',
};

const basePerks = [
    { title: 'Verified pros', text: 'ID-checked before they take bookings' },
    { title: 'Prices upfront', text: 'no haggling' },
    { title: 'Studio or home service', text: 'they can come to you' },
    { title: 'Instant confirmation', text: 'no back-and-forth DMs' },
    { title: 'Real reviews only', text: 'from completed bookings' },
];

interface CategoryTile {
    category: string;
    label: string;
    hint: string;
    icon: LucideIcon;
    className: string;
}

const categoryTiles: CategoryTile[] = [
    {
        category: 'Salon',
        label: 'Hair & salons',
        hint: 'Knotless, silk press, wig installs, locs and treatments.',
        icon: Store,
        className: 'col-span-2 row-span-2 bg-forest text-white',
    },
    {
        category: 'Nails',
        label: 'Nails',
        hint: 'Gel, acrylic, BIAB, pedicures',
        icon: Droplet,
        className: 'bg-lime text-forest',
    },
    {
        category: 'Barbing',
        label: 'Barbers',
        hint: 'Cuts, fades, beard trims, home visits',
        icon: Scissors,
        className: 'row-span-2 bg-ink text-white',
    },
    {
        category: 'Makeup',
        label: 'Makeup',
        hint: 'Soft glam, bridal, gele',
        icon: Palette,
        className: 'bg-mint text-ink',
    },
    {
        category: 'Spa & Massage',
        label: 'Spa & massage',
        hint: 'Massage, facials, wellness',
        icon: Flower2,
        className: 'bg-mint text-ink',
    },
    {
        category: 'Cleaning',
        label: 'Home cleaning',
        hint: 'Deep cleans, move-in',
        icon: Sparkles,
        className: 'bg-lime text-forest',
    },
];

const onlinePaymentStep = {
    title: 'Pay safely',
    text: 'Pay by card or bank transfer. We hold it until after your appointment.',
};
const inPersonStep = {
    title: 'Pay at your visit',
    text: 'Nothing to pay when you book. Settle up with your pro on the day.',
};

const baseSteps = [
    {
        title: 'Find your pro',
        text: 'Search by service and area. Compare prices, photos and verified reviews side by side.',
    },
    {
        title: 'Pick a time',
        text: 'See live availability and book in a few taps — at the studio or at home.',
    },
];

function HeroSearch() {
    const [search, setSearch] = useState('');
    const [location, setLocation] = useState('');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(explore.index(), {
            search: search || undefined,
            location: location || undefined,
        });
    };

    return (
        <form
            onSubmit={submit}
            className="mt-2 flex w-full max-w-205 flex-wrap gap-1 rounded-[22px] bg-white p-2 text-left"
        >
            <label className="flex flex-[1.3_1_200px] cursor-text flex-col gap-0.5 rounded-2xl px-4 py-2.5 transition focus-within:bg-mint">
                <span className="text-xs font-bold text-ink">What</span>
                <input
                    autoFocus
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Braids, nails, AC repair…"
                    className="bg-transparent text-[15px] text-ink caret-forest outline-none placeholder:text-moss"
                />
            </label>
            <span className="my-3 hidden w-px bg-line sm:block" />
            <label className="flex flex-[1_1_160px] cursor-text flex-col gap-0.5 rounded-2xl px-4 py-2.5 transition focus-within:bg-mint">
                <span className="text-xs font-bold text-ink">Where</span>
                <input
                    value={location}
                    onChange={(event) => setLocation(event.target.value)}
                    placeholder="Lekki, Lagos"
                    className="bg-transparent text-[15px] text-ink caret-forest outline-none placeholder:text-moss"
                />
            </label>
            <button
                type="submit"
                className="flex h-15 w-full items-center justify-center gap-2.5 rounded-2xl bg-lime px-6.5 font-bold text-forest sm:w-auto"
            >
                Search
            </button>
        </form>
    );
}

const heroTimeSlots = ['9:00', '10:30', '12:00', '2:30'];

function HeroPhone({ hasOnlinePayments }: { hasOnlinePayments: boolean }) {
    return (
        <div className="relative -mb-24 w-[300px] sm:w-[340px]" aria-hidden>
            <div className="absolute top-20 -left-16 z-10 hidden -rotate-6 items-center gap-2 rounded-full bg-lime px-4 py-2.5 text-sm font-bold text-forest shadow-xl sm:flex">
                <BadgeCheck className="size-4" /> Verified pro
            </div>
            <div className="absolute top-64 -right-14 z-10 hidden rotate-3 items-center gap-2.5 rounded-2xl bg-white px-4 py-3 shadow-xl sm:flex">
                <span className="flex size-8 items-center justify-center rounded-full bg-mint">
                    <Check className="size-4 text-leaf" />
                </span>
                <span className="text-left">
                    <span className="block text-sm font-bold text-ink">
                        Booked!
                    </span>
                    <span className="block text-xs text-moss">
                        Sat, 10:30 am
                    </span>
                </span>
            </div>

            <div className="rotate-[4deg] rounded-[48px] bg-ink p-2.5 shadow-[0_40px_80px_-20px_rgba(0,0,0,0.6)] ring-1 ring-white/10">
                <div className="overflow-hidden rounded-[40px] bg-white">
                    <div className="flex items-center justify-between px-6 pt-4 text-[11px] font-semibold text-ink">
                        <span>9:41</span>
                        <span className="h-5 w-20 rounded-full bg-ink" />
                        <span>100%</span>
                    </div>

                    <div className="mx-3 mt-3 h-32 overflow-hidden rounded-[26px] bg-forest">
                        <div className="flex h-full items-end justify-between bg-[radial-gradient(circle_at_80%_20%,rgba(200,241,105,0.35),transparent_55%)] p-4">
                            <div className="text-left text-white">
                                <p className="text-[15px] font-bold">
                                    Amaka's Braid Studio
                                </p>
                                <p className="flex items-center gap-1 text-xs text-sage">
                                    <Star className="size-3 fill-lime text-lime" />{' '}
                                    4.9 · 212 reviews · Lekki
                                </p>
                            </div>
                            <Scissors
                                className="size-9 text-lime"
                                strokeWidth={1.4}
                            />
                        </div>
                    </div>

                    <div className="space-y-4 px-5 pt-4 pb-28 text-left">
                        <div className="flex items-center justify-between rounded-2xl bg-paper p-3.5 ring-1 ring-line">
                            <div>
                                <p className="text-sm font-bold text-ink">
                                    Knotless braids
                                </p>
                                <p className="text-xs text-moss">
                                    Mid-back · 4 hrs
                                </p>
                            </div>
                            <p className="text-sm font-bold text-ink">
                                ₦35,000
                            </p>
                        </div>

                        <div>
                            <p className="mb-2 text-xs font-bold text-ink">
                                Saturday, 14 Dec
                            </p>
                            <div className="grid grid-cols-4 gap-1.5">
                                {heroTimeSlots.map((slot) => (
                                    <span
                                        key={slot}
                                        className={cn(
                                            'rounded-full py-2 text-center text-xs font-semibold',
                                            slot === '10:30'
                                                ? 'bg-forest text-white'
                                                : 'bg-paper text-ink ring-1 ring-line',
                                        )}
                                    >
                                        {slot}
                                    </span>
                                ))}
                            </div>
                        </div>

                        <div className="flex items-center gap-2 rounded-2xl bg-mint px-3.5 py-2.5 text-xs font-medium text-leaf">
                            <Lock className="size-3.5" />
                            {hasOnlinePayments
                                ? 'Your payment is held until after your visit'
                                : 'Nothing to pay until your visit'}
                        </div>

                        <span className="flex h-12 items-center justify-center rounded-full bg-lime text-sm font-bold text-forest">
                            Confirm booking
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}

function HeroWaves() {
    return (
        <svg
            className="relative -mt-16 block h-28 w-full sm:h-36"
            viewBox="0 0 1440 160"
            preserveAspectRatio="none"
            aria-hidden
        >
            <path
                d="M0 70 C 180 10, 360 130, 540 70 S 900 10, 1080 70 S 1360 130, 1440 60 L1440 160 L0 160 Z"
                fill="#C8F169"
            />
            <path
                d="M0 105 C 180 45, 360 165, 540 105 S 900 45, 1080 105 S 1360 165, 1440 95 L1440 160 L0 160 Z"
                fill="#13201B"
            />
        </svg>
    );
}

export default function Welcome({
    featuredProviders,
    plans = [],
    trialDays = 30,
}: WelcomeProps) {
    const hasOnlinePayments =
        usePage<SharedData>().props.features?.online_payments ?? true;
    const perks = [
        ...basePerks,
        hasOnlinePayments ? onlinePaymentPerk : inPersonPerk,
    ];
    const steps = [
        ...baseSteps,
        hasOnlinePayments ? onlinePaymentStep : inPersonStep,
    ];

    return (
        <GuestLayout nav="none">
            {/* The meta description comes from the server (App\Support\Seo), so search and AI crawlers see it without JavaScript. */}
            <Head title="Book trusted artisans near you" />

            {/* Hero */}
            <StackSheet lifted={false} className="bg-forest">
                <ContourLines />
                <SiteNav variant="dark" />
                <div className="relative mx-auto grid max-w-[1240px] grid-cols-1 gap-12 px-4 pt-12 sm:px-6 sm:pt-16 lg:grid-cols-[1fr_380px] lg:gap-10">
                    <div className="flex flex-col gap-7 lg:pb-36">
                        <h1 className="font-display text-[46px] leading-[0.9] tracking-[-0.02em] text-white uppercase min-[400px]:text-[52px] sm:text-[84px] lg:text-[100px]">
                            Book <br className="sm:hidden" />
                            your pro,
                            <br />
                            <span className="text-lime">your way.</span>
                        </h1>
                        <div className="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm font-medium text-sage">
                            <span className="inline-flex items-center gap-1.5">
                                <BadgeCheck className="size-4 text-lime" />{' '}
                                ID-verified pros
                            </span>
                            <span className="hidden h-4 w-px bg-white/20 sm:block" />
                            <span className="inline-flex items-center gap-1.5">
                                <Lock className="size-4 text-lime" />
                                {hasOnlinePayments
                                    ? 'Payment held until after your visit'
                                    : 'Pay at your visit'}
                            </span>
                        </div>
                        <p className="text-[17px] leading-relaxed text-[#C9E2D3] lg:hidden">
                            Hair, nails, barbers, cleaners and technicians. Real
                            prices, real reviews, booked in seconds.
                        </p>
                        <div className="flex flex-col gap-5 lg:mt-4">
                            <HeroSearch />
                            <div className="-mx-4 flex items-center gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0">
                                <span className="mr-1 shrink-0 text-sm font-medium text-sage">
                                    Popular:
                                </span>
                                {[
                                    'Knotless braids',
                                    'Gel nails',
                                    'Barbing',
                                    'Deep cleaning',
                                    'AC repair',
                                ].map((term) => (
                                    <Link
                                        key={term}
                                        href={explore.index({
                                            query: { search: term },
                                        })}
                                        className="shrink-0 rounded-full bg-white/8 px-4 py-2 text-sm font-semibold text-white ring-1 ring-white/12 transition hover:bg-white/15"
                                    >
                                        {term}
                                    </Link>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-col gap-10 lg:pt-4">
                        <div className="hidden flex-col gap-6 lg:flex">
                            <p className="text-lg leading-relaxed text-[#C9E2D3]">
                                Hair, nails, barbers, cleaners and technicians.
                                See real prices and reviews, pick a time, and
                                pay{' '}
                                {hasOnlinePayments
                                    ? 'safely online'
                                    : 'at your visit'}
                                . All in one place.
                            </p>
                            <div className="flex flex-wrap gap-3">
                                <Link
                                    href={explore.index()}
                                    className="inline-flex h-14 items-center gap-2.5 rounded-full bg-lime px-7 text-[15px] font-bold text-forest transition hover:brightness-105"
                                >
                                    Find a pro <ArrowRight className="size-4" />
                                </Link>
                                <Link
                                    href={becomeProvider()}
                                    className="inline-flex h-14 items-center rounded-full border border-white/20 px-7 text-[15px] font-bold text-white transition hover:bg-white/10"
                                >
                                    I'm a pro
                                </Link>
                            </div>
                        </div>
                        <div className="flex justify-center">
                            <HeroPhone hasOnlinePayments={hasOnlinePayments} />
                        </div>
                    </div>
                </div>

                <HeroWaves />

                <div className="group relative overflow-hidden border-t border-white/10 bg-ink py-6.5">
                    <div className="flex w-max animate-marquee group-hover:[animation-play-state:paused] motion-reduce:animate-none">
                        {[...perks, ...perks].map((perk, index) => (
                            <span
                                key={index}
                                aria-hidden={index >= perks.length}
                                className="inline-flex items-center gap-3.5 px-9 text-[22px] font-bold whitespace-nowrap text-white"
                            >
                                <Sparkles className="size-5 fill-lime text-lime" />
                                {perk.title}
                                <span className="text-lg font-medium text-sage">
                                    {perk.text}
                                </span>
                            </span>
                        ))}
                    </div>
                </div>
            </StackSheet>

            {/* Categories */}
            <StackSheet className="bg-white pt-20 pb-24 sm:pt-24 sm:pb-28">
                <div className="mx-auto flex max-w-[1240px] flex-col gap-10 px-4 sm:px-6">
                    <SectionTitle
                        align="center"
                        title={
                            <>
                                What are you
                                <br />
                                booking today?
                            </>
                        }
                        text="From your Saturday braids to a deep clean before the in-laws visit. One app for the pros you rely on."
                    >
                        <Link
                            href={explore.index()}
                            className="rounded-full bg-mint px-5 py-2.5 text-sm font-bold text-forest transition hover:bg-lime"
                        >
                            All categories
                        </Link>
                    </SectionTitle>
                    <div className="grid auto-rows-[160px] grid-cols-2 gap-3 sm:auto-rows-[200px] sm:gap-4 md:auto-rows-[220px] md:grid-cols-5">
                        {categoryTiles.map(
                            (
                                {
                                    category,
                                    label,
                                    hint,
                                    icon: Icon,
                                    className,
                                },
                                index,
                            ) => (
                                <Link
                                    key={category}
                                    href={explore.index({
                                        query: { category },
                                    })}
                                    className={`relative flex flex-col justify-end overflow-hidden rounded-[24px] p-5 transition hover:-translate-y-0.5 hover:shadow-lg sm:rounded-[28px] sm:p-6 ${className}`}
                                >
                                    <Icon
                                        aria-hidden
                                        strokeWidth={0.7}
                                        className={`absolute -top-8 -right-9 opacity-20 ${index === 0 ? 'size-95' : 'size-48'}`}
                                    />
                                    <span
                                        className={`relative font-bold tracking-tight ${index === 0 ? 'text-4xl' : 'text-2xl'}`}
                                    >
                                        {label}
                                    </span>
                                    <span className="relative mt-1 text-sm opacity-75">
                                        {hint}
                                    </span>
                                    {index === 0 && (
                                        <span className="relative mt-5 flex h-12 items-center gap-2 self-start rounded-full bg-lime px-5.5 text-[15px] font-bold text-forest">
                                            Browse salons{' '}
                                            <ArrowRight className="size-4" />
                                        </span>
                                    )}
                                </Link>
                            ),
                        )}
                    </div>
                </div>

                {/* How it works */}
                <div className="mx-2 mt-20 rounded-[32px] bg-ink pt-20 pb-24 sm:mx-4 sm:mt-24 sm:rounded-[44px] sm:pt-24 sm:pb-28">
                    <div className="mx-auto flex max-w-[1240px] flex-col gap-12 px-4 sm:px-6">
                        <div className="flex flex-wrap items-end justify-between gap-6">
                            <h2 className="font-display text-5xl leading-[0.92] text-white uppercase sm:text-7xl">
                                Booked in
                                <br />
                                <span className="text-lime">three taps.</span>
                            </h2>
                            <p className="max-w-95 text-lg leading-relaxed text-sage">
                                From “I need my hair done” to booked, in under a
                                minute. No DMs, no waiting for a reply.
                            </p>
                        </div>
                        <div className={swipeRowClassName}>
                            {steps.map((step, index) => (
                                <div
                                    key={step.title}
                                    className={cn(
                                        'flex flex-col gap-5',
                                        swipeItemClassName,
                                    )}
                                >
                                    <div
                                        className={cn(
                                            'relative flex h-64 items-center justify-center overflow-hidden rounded-[32px] p-7 sm:h-72',
                                            stepPanelClasses[index],
                                        )}
                                    >
                                        <span className="absolute top-5 left-6 font-display text-sm opacity-60">
                                            0{index + 1}
                                        </span>
                                        {index === 0 && <FindProSnippet />}
                                        {index === 1 && <PickTimeSnippet />}
                                        {index === 2 && (
                                            <PaySnippet
                                                hasOnlinePayments={
                                                    hasOnlinePayments
                                                }
                                            />
                                        )}
                                    </div>
                                    <div className="flex flex-col gap-1.5 px-1">
                                        <div className="text-xl font-bold text-white">
                                            {step.title}
                                        </div>
                                        <p className="leading-relaxed text-sage">
                                            {step.text}
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                <div className="pt-24 sm:pt-28">
                    {/* Featured */}
                    {featuredProviders.length > 0 && (
                        <div className="mx-auto mb-26 flex max-w-[1240px] flex-col gap-10 px-4 sm:px-6">
                            <SectionTitle
                                eyebrow="Loved by customers"
                                title="Top-rated this week"
                            >
                                <Link
                                    href={explore.index()}
                                    className="rounded-full bg-mint px-5 py-2.5 text-sm font-bold text-forest transition hover:bg-lime"
                                >
                                    See all pros
                                </Link>
                            </SectionTitle>
                            <div
                                className={cn(
                                    swipeRowClassName,
                                    'sm:grid-cols-2 lg:grid-cols-4',
                                )}
                            >
                                {featuredProviders.map((provider) => (
                                    <div
                                        key={provider.id}
                                        className={swipeItemClassName}
                                    >
                                        <ProviderCard provider={provider} />
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* Trust */}
                    <div className="mx-auto flex max-w-[1240px] flex-col gap-10 px-4 sm:px-6">
                        <SectionTitle
                            eyebrow="Peace of mind"
                            title={
                                <>
                                    No stood-ups.
                                    <br />
                                    No catfish.
                                </>
                            }
                            text="Every booking runs through the same checks, so the pro you see is the pro who shows up."
                        />
                        <div className={swipeRowClassName}>
                            <TrustCard
                                title="The badge means something"
                                text="We check ID, address and phone before a pro can take a single booking."
                            >
                                <div className="flex items-center gap-3 rounded-2xl border border-line bg-white p-4">
                                    <span className="grid size-11 place-items-center rounded-full bg-forest font-bold text-lime">
                                        AO
                                    </span>
                                    <div className="flex-1">
                                        <div className="text-[15px] font-bold">
                                            Amara Okafor
                                        </div>
                                        <div className="text-[13px] text-moss">
                                            Makeup artist
                                        </div>
                                    </div>
                                    <span className="flex items-center gap-1 rounded-full bg-mint px-2 py-1 text-xs font-bold text-forest">
                                        <BadgeCheck className="size-3.5" />{' '}
                                        Verified
                                    </span>
                                </div>
                            </TrustCard>

                            {hasOnlinePayments ? (
                                <EscrowTrustCard />
                            ) : (
                                <PricesTrustCard />
                            )}

                            <TrustCard
                                title="Reviews you can trust"
                                text="Only people who actually completed a booking can leave one."
                            >
                                <div className="flex flex-col gap-2.5 rounded-2xl border border-line bg-white p-4">
                                    <div className="flex items-center gap-1">
                                        {[1, 2, 3, 4, 5].map((star) => (
                                            <Star
                                                key={star}
                                                className="size-3.5 fill-forest text-forest"
                                            />
                                        ))}
                                    </div>
                                    <p className="text-sm leading-snug">
                                        Silky, bouncy and no heat damage. Booked
                                        in two minutes.
                                    </p>
                                    <span className="self-start rounded-full bg-mint px-2 py-1 text-xs font-bold text-leaf">
                                        Booked &amp; completed
                                    </span>
                                </div>
                            </TrustCard>
                        </div>
                    </div>
                </div>
            </StackSheet>

            {/* For business, pricing and closing band share one sheet */}
            <StackSheet className="bg-lime">
                <div className="relative overflow-hidden pt-20 pb-24 sm:pt-24 sm:pb-28">
                    <BusinessSquiggles />
                    <div className="relative mx-auto grid max-w-[1240px] items-center gap-12 px-4 sm:px-6 lg:grid-cols-[1.2fr_1fr]">
                        <div className="relative flex flex-col gap-5">
                            <span className="self-start rounded-full bg-forest px-3.5 py-1.5 text-[13px] font-bold text-lime">
                                For business
                            </span>
                            <h2 className="font-display text-5xl leading-[0.92] text-forest uppercase sm:text-7xl">
                                Fill your
                                <br />
                                calendar.
                            </h2>
                            <p className="max-w-110 text-[17px] leading-relaxed text-forest/80">
                                {hasOnlinePayments
                                    ? 'Get paid upfront. '
                                    : 'Skip the DMs. '}
                                Online booking,{' '}
                                {hasOnlinePayments ? 'upfront payments, ' : ''}
                                team schedules and reviews, all from one
                                dashboard.
                            </p>
                            <Link
                                href={becomeProvider()}
                                className="flex h-14 items-center gap-2.5 self-start rounded-full bg-forest px-7 font-bold text-white transition hover:bg-forest-deep"
                            >
                                List your business{' '}
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                        <BusinessSnippet />
                    </div>
                </div>

                {/* Pricing */}
                {plans.length > 0 && (
                    <PricingSection plans={plans} trialDays={trialDays} />
                )}

                {/* Closing band */}
                <div className="relative overflow-hidden bg-ink pt-28 pb-32 sm:pt-36 sm:pb-40">
                    <div
                        className="pointer-events-none absolute inset-0 flex flex-col justify-center gap-1 opacity-[0.06] select-none"
                        aria-hidden
                    >
                        {[0, 1, 2, 3, 4, 5, 6, 7].map((row) => (
                            <span
                                key={row}
                                className={cn(
                                    'font-display text-6xl whitespace-nowrap text-white uppercase',
                                    row % 2 === 1 && '-translate-x-40',
                                )}
                            >
                                Book it. Show up. Shine. Book it. Show up.
                                Shine. Book it. Show up. Shine.
                            </span>
                        ))}
                    </div>
                    <p className="relative mx-auto max-w-[1240px] px-4 text-center font-display text-5xl leading-[0.92] text-white uppercase sm:px-6 sm:text-8xl">
                        Book it.
                        <br />
                        Show up.
                        <br />
                        <span className="text-lime">Shine.</span>
                    </p>
                </div>
            </StackSheet>

            <KiroChat />
        </GuestLayout>
    );
}

/** Plans for businesses. Only rendered while provider subscriptions are switched on. */
function PricingSection({
    plans,
    trialDays,
}: {
    plans: PricingPlan[];
    trialDays: number;
}) {
    const featuredIndex = plans.length > 1 ? plans.length - 1 : -1;

    return (
        <section
            id="pricing"
            className="scroll-mt-4 bg-paper pt-20 pb-24 sm:pt-24 sm:pb-28"
        >
            <div className="mx-auto flex max-w-[1240px] flex-col gap-10 px-4 sm:px-6">
                <SectionTitle
                    eyebrow="Pricing for business"
                    title={
                        <>
                            One flat fee.
                            <br />
                            No commission.
                        </>
                    }
                    text={`Try everything free for ${trialDays} days. After that, pick a plan to stay listed. You keep every naira your clients pay you.`}
                />
                <div className="grid gap-4 md:grid-cols-2 md:gap-6 lg:max-w-[920px]">
                    {plans.map((plan, index) => {
                        const isFeatured = index === featuredIndex;

                        return (
                            <article
                                key={plan.id}
                                className={cn(
                                    'flex flex-col gap-6 rounded-[28px] p-7',
                                    isFeatured
                                        ? 'bg-forest text-white'
                                        : 'border border-line bg-white text-ink',
                                )}
                            >
                                <div className="flex flex-col gap-2">
                                    <span
                                        className={cn(
                                            'text-sm font-bold',
                                            isFeatured
                                                ? 'text-lime'
                                                : 'text-leaf',
                                        )}
                                    >
                                        {plan.name}
                                    </span>
                                    <div className="flex items-baseline gap-2">
                                        <span
                                            className={cn(
                                                'font-display text-6xl leading-none',
                                                isFeatured
                                                    ? 'text-lime'
                                                    : 'text-forest',
                                            )}
                                        >
                                            ₦{plan.price.toLocaleString()}
                                        </span>
                                        <span
                                            className={cn(
                                                'text-sm',
                                                isFeatured
                                                    ? 'text-sage'
                                                    : 'text-moss',
                                            )}
                                        >
                                            / month
                                        </span>
                                    </div>
                                    {plan.description && (
                                        <p
                                            className={cn(
                                                'text-[15px] leading-relaxed',
                                                isFeatured
                                                    ? 'text-white/75'
                                                    : 'text-moss',
                                            )}
                                        >
                                            {plan.description}
                                        </p>
                                    )}
                                </div>
                                <ul className="flex flex-1 flex-col gap-3">
                                    {plan.features.map((feature) => (
                                        <li
                                            key={feature}
                                            className="flex items-start gap-3 text-[15px]"
                                        >
                                            <Check
                                                className={cn(
                                                    'mt-0.5 size-4 shrink-0',
                                                    isFeatured
                                                        ? 'text-lime'
                                                        : 'text-leaf',
                                                )}
                                            />
                                            {feature}
                                        </li>
                                    ))}
                                </ul>
                                <Link
                                    href={becomeProvider()}
                                    className={cn(
                                        'flex h-14 items-center justify-center gap-2.5 rounded-full font-bold transition',
                                        isFeatured
                                            ? 'bg-lime text-forest hover:bg-lime/90'
                                            : 'bg-forest text-white hover:bg-forest-deep',
                                    )}
                                >
                                    Start {trialDays}-day free trial{' '}
                                    <ArrowRight className="size-4" />
                                </Link>
                            </article>
                        );
                    })}
                </div>
                <p className="text-sm text-moss">
                    No card needed to start. Clients pay you directly, and
                    Proxideck never takes a cut of your bookings.
                </p>
            </div>
        </section>
    );
}

/** Swipeable row on phones, regular grid from tablet up. */
const swipeRowClassName =
    '-mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto scroll-px-4 px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:snap-none sm:overflow-visible sm:px-0 sm:pb-0 md:grid-cols-3 md:gap-6';
const swipeItemClassName = 'w-[84%] shrink-0 snap-start sm:w-auto';

const stepPanelClasses = [
    'bg-lime text-forest',
    'bg-mint text-forest',
    'bg-forest text-lime ring-1 ring-white/10',
];

function SectionTitle({
    eyebrow,
    title,
    text,
    align = 'start',
    children,
}: {
    eyebrow?: string;
    title: ReactNode;
    text?: string;
    align?: 'start' | 'center';
    children?: ReactNode;
}) {
    const isCentered = align === 'center';

    return (
        <div
            className={cn(
                'flex flex-wrap gap-6',
                isCentered
                    ? 'flex-col items-center text-center'
                    : 'items-end justify-between',
            )}
        >
            <div
                className={cn(
                    'flex flex-col gap-4',
                    isCentered && 'items-center',
                )}
            >
                {eyebrow && (
                    <span className="text-xs font-bold tracking-[0.2em] text-leaf uppercase">
                        {eyebrow}
                    </span>
                )}
                <h2 className="font-display text-[40px] leading-[0.92] text-forest uppercase sm:text-6xl">
                    {title}
                </h2>
                {text && (
                    <p className="max-w-115 text-lg leading-relaxed text-moss">
                        {text}
                    </p>
                )}
            </div>
            {children}
        </div>
    );
}

function FindProSnippet() {
    return (
        <div className="w-full max-w-72 space-y-2.5" aria-hidden>
            <div className="flex items-center gap-2 rounded-full bg-white px-4 py-3 text-sm font-semibold text-ink shadow-sm">
                <Scissors className="size-4 text-leaf" /> Braids · Lekki
            </div>
            {[
                {
                    name: "Amaka's Braid Studio",
                    meta: '4.9 · ₦35,000',
                    initials: 'AB',
                },
                {
                    name: 'Crown & Coils',
                    meta: '4.8 · ₦28,000',
                    initials: 'CC',
                },
            ].map((result) => (
                <div
                    key={result.name}
                    className="flex items-center gap-3 rounded-2xl bg-white/80 p-3 text-left"
                >
                    <span className="grid size-9 place-items-center rounded-full bg-forest text-xs font-bold text-lime">
                        {result.initials}
                    </span>
                    <span className="flex-1">
                        <span className="block text-sm font-bold text-ink">
                            {result.name}
                        </span>
                        <span className="flex items-center gap-1 text-xs text-moss">
                            <Star className="size-3 fill-forest text-forest" />{' '}
                            {result.meta}
                        </span>
                    </span>
                    <BadgeCheck className="size-4 text-leaf" />
                </div>
            ))}
        </div>
    );
}

function PickTimeSnippet() {
    return (
        <div
            className="w-full max-w-72 rounded-3xl bg-white p-4 text-left shadow-sm"
            aria-hidden
        >
            <p className="mb-3 text-sm font-bold text-ink">December</p>
            <div className="mb-4 grid grid-cols-5 gap-1.5">
                {['Thu 12', 'Fri 13', 'Sat 14', 'Sun 15', 'Mon 16'].map(
                    (day) => {
                        const [weekday, date] = day.split(' ');

                        return (
                            <span
                                key={day}
                                className={cn(
                                    'flex flex-col items-center rounded-xl py-1.5 text-[11px]',
                                    date === '14'
                                        ? 'bg-forest text-white'
                                        : 'bg-paper text-moss',
                                )}
                            >
                                {weekday}
                                <span className="text-sm font-bold">
                                    {date}
                                </span>
                            </span>
                        );
                    },
                )}
            </div>
            <div className="grid grid-cols-3 gap-1.5">
                {['9:00', '10:30', '12:00'].map((slot) => (
                    <span
                        key={slot}
                        className={cn(
                            'rounded-full py-1.5 text-center text-xs font-semibold',
                            slot === '10:30'
                                ? 'bg-lime text-forest'
                                : 'bg-paper text-ink',
                        )}
                    >
                        {slot}
                    </span>
                ))}
            </div>
        </div>
    );
}

function PaySnippet({ hasOnlinePayments }: { hasOnlinePayments: boolean }) {
    return (
        <div
            className="w-full max-w-72 rounded-3xl bg-white/6 p-5 text-left ring-1 ring-white/10"
            aria-hidden
        >
            <div className="flex items-center justify-between text-sm text-sage">
                <span>Knotless braids</span>
                <span className="font-bold text-white">₦35,000</span>
            </div>
            <div className="mt-3 flex items-center justify-between border-t border-white/10 pt-3 text-sm text-sage">
                <span>
                    {hasOnlinePayments
                        ? 'Held until your visit'
                        : 'To pay today'}
                </span>
                <span className="font-bold text-lime">
                    {hasOnlinePayments ? '₦35,000' : '₦0'}
                </span>
            </div>
            <span className="mt-5 flex h-11 items-center justify-center gap-2 rounded-full bg-lime text-sm font-bold text-forest">
                <Lock className="size-3.5" />{' '}
                {hasOnlinePayments ? 'Pay securely' : 'Confirm booking'}
            </span>
        </div>
    );
}

function BusinessSnippet() {
    return (
        <div
            className="relative mx-auto w-full max-w-90 rotate-2 rounded-[28px] bg-white p-5 shadow-[0_30px_60px_-25px_rgba(14,59,46,0.55)]"
            aria-hidden
        >
            <div className="flex items-center justify-between">
                <p className="text-sm font-bold text-ink">Today</p>
                <span className="rounded-full bg-mint px-2.5 py-1 text-xs font-bold text-leaf">
                    6 bookings
                </span>
            </div>
            <div className="mt-4 space-y-2">
                {[
                    { time: '9:00', client: 'Tolu A.', service: 'Silk press' },
                    {
                        time: '11:30',
                        client: 'Ngozi E.',
                        service: 'Knotless braids',
                    },
                    { time: '3:00', client: 'Ife O.', service: 'Wig install' },
                ].map((booking) => (
                    <div
                        key={booking.time}
                        className="flex items-center gap-3 rounded-2xl bg-paper p-3"
                    >
                        <span className="w-11 text-xs font-bold text-moss">
                            {booking.time}
                        </span>
                        <span className="flex-1">
                            <span className="block text-sm font-bold text-ink">
                                {booking.client}
                            </span>
                            <span className="block text-xs text-moss">
                                {booking.service}
                            </span>
                        </span>
                        <Check className="size-4 text-leaf" />
                    </div>
                ))}
            </div>
            <div className="mt-4 flex items-center justify-between rounded-2xl bg-forest px-4 py-3">
                <span className="text-xs text-sage">This week</span>
                <span className="font-bold text-lime">₦412,000</span>
            </div>
        </div>
    );
}

function BusinessSquiggles() {
    return (
        <svg
            className="pointer-events-none absolute -right-24 -bottom-20 h-[420px] w-[620px] opacity-25"
            viewBox="0 0 620 420"
            fill="none"
            aria-hidden
        >
            <path
                d="M20 380 C 120 200, 260 420, 340 240 S 520 60, 600 180"
                stroke="#0E3B2E"
                strokeWidth="38"
                strokeLinecap="round"
            />
            <path
                d="M60 60 C 160 160, 240 20, 360 100 S 540 300, 610 40"
                stroke="#0E3B2E"
                strokeWidth="22"
                strokeLinecap="round"
            />
        </svg>
    );
}

const escrowSteps = [
    {
        label: 'You pay ₦5,000 deposit',
        day: 'Mon',
        icon: 'check' as const,
        labelClassName: 'font-semibold text-white',
    },
    {
        label: 'Held by Proxideck',
        day: 'Mon–Sat',
        icon: 'lock' as const,
        labelClassName: 'font-semibold text-white',
    },
    {
        label: 'Released after your appointment',
        day: 'Sat',
        icon: 'pending' as const,
        labelClassName: 'text-[#C9E2D3]',
    },
];

function EscrowTrustCard() {
    return (
        <div
            className={cn(
                'flex flex-col overflow-hidden rounded-[28px] border border-forest bg-forest text-white',
                swipeItemClassName,
            )}
        >
            <div className="flex h-55 flex-col justify-center px-7 py-7">
                {escrowSteps.map((step, index) => (
                    <div key={step.label}>
                        <div className="flex items-center gap-3.5">
                            {step.icon === 'check' && (
                                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-lime text-forest">
                                    <Check
                                        className="size-3.5"
                                        strokeWidth={3}
                                        aria-hidden
                                    />
                                </span>
                            )}
                            {step.icon === 'lock' && (
                                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-lime text-forest">
                                    <Lock className="size-3.5" aria-hidden />
                                </span>
                            )}
                            {step.icon === 'pending' && (
                                <span
                                    className="size-7 shrink-0 rounded-full border-2 border-dashed border-lime/60"
                                    aria-hidden
                                />
                            )}
                            <span
                                className={`flex-1 text-[15px] ${step.labelClassName}`}
                            >
                                {step.label}
                            </span>
                            <span className="text-xs text-sage">
                                {step.day}
                            </span>
                        </div>
                        {index < escrowSteps.length - 1 && (
                            <div
                                className={cn(
                                    'ml-[13px] h-[18px] w-0.5',
                                    index === 0 ? 'bg-lime' : 'bg-lime/35',
                                )}
                                aria-hidden
                            />
                        )}
                    </div>
                ))}
            </div>
            <div className="flex flex-col gap-1.5 border-t border-white/10 px-7 pt-6 pb-7">
                <div className="text-xl font-bold">
                    Your money waits with us
                </div>
                <p className="text-[15px] leading-relaxed text-sage">
                    No-show or cancelled by the pro? Your money goes back to the
                    way you paid.
                </p>
            </div>
        </div>
    );
}

function PricesTrustCard() {
    return (
        <TrustCard
            title="Know the price first"
            text="See the full price before you book, then pay your pro at the visit."
        >
            <div className="flex flex-col gap-2.5 rounded-2xl border border-line bg-white p-4 text-[15px]">
                <div className="flex justify-between">
                    <span>Silk press</span>
                    <strong>₦25,000</strong>
                </div>
                <div className="flex justify-between border-t border-line pt-2.5 text-moss">
                    <span>To pay today</span>
                    <strong className="text-leaf">₦0</strong>
                </div>
            </div>
        </TrustCard>
    );
}

function TrustCard({
    title,
    text,
    children,
}: {
    title: string;
    text: string;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'flex flex-col overflow-hidden rounded-[28px] border border-line',
                swipeItemClassName,
            )}
        >
            <div className="flex h-55 flex-col justify-center bg-paper p-7">
                {children}
            </div>
            <div className="flex flex-col gap-1.5 px-7 pt-6 pb-7">
                <div className="text-xl font-bold">{title}</div>
                <p className="leading-relaxed text-moss">{text}</p>
            </div>
        </div>
    );
}
