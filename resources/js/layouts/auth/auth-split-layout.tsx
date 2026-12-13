import BrandLogo from '@/components/brand-logo';
import BrandMark from '@/components/brand-mark';
import { ContourLines } from '@/components/site/contour-lines';
import { home } from '@/routes';
import { Link } from '@inertiajs/react';
import { BadgeCheck, Check, Lock, Star } from 'lucide-react';
import { type PropsWithChildren } from 'react';

interface AuthLayoutProps {
    title?: string;
    description?: string;
}

export default function AuthSplitLayout({
    children,
    title,
    description,
}: PropsWithChildren<AuthLayoutProps>) {
    return (
        <div className="flex min-h-screen flex-col bg-forest font-heading text-ink lg:flex-row lg:bg-white">
            {/* Phones: short brand band above the form sheet */}
            <div className="relative overflow-hidden px-5 pt-5 pb-18 lg:hidden">
                <ContourLines />
                <Link
                    href={home()}
                    prefetch
                    aria-label="Proxideck home"
                    className="relative inline-flex"
                >
                    <BrandLogo onDark />
                </Link>
                <div className="relative mt-10 flex flex-col gap-3">
                    <h1 className="font-display text-[40px] leading-[0.92] text-white uppercase">
                        {title}
                    </h1>
                    {description && (
                        <p className="text-[15px] leading-relaxed text-[#C9E2D3]">
                            {description}
                        </p>
                    )}
                </div>
            </div>

            {/* Form side */}
            <div className="relative -mt-10 flex flex-1 flex-col rounded-t-[32px] bg-white lg:mt-0 lg:min-h-screen lg:rounded-none">
                <div className="hidden items-center justify-between px-10 pt-8 lg:flex">
                    <Link href={home()} prefetch aria-label="Proxideck home">
                        <BrandLogo />
                    </Link>
                    <Link
                        href={home()}
                        className="text-sm font-semibold text-moss transition hover:text-forest"
                    >
                        Back to site
                    </Link>
                </div>

                <main className="flex flex-1 justify-center px-5 pt-8 pb-10 lg:items-center lg:px-10 lg:py-10">
                    <div className="w-full max-w-[420px]">
                        <div className="mb-8 hidden flex-col gap-3 lg:flex">
                            <h1 className="font-display text-5xl leading-[0.92] text-forest uppercase">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-[15px] leading-relaxed text-balance text-moss">
                                    {description}
                                </p>
                            )}
                        </div>

                        <div className="auth-form">{children}</div>
                    </div>
                </main>

                <div className="flex items-center justify-between gap-4 px-5 pb-6 text-xs text-moss lg:px-10 lg:pb-8">
                    <span>© {new Date().getFullYear()} Proxideck</span>
                    <a
                        href="mailto:hello@proxideck.com"
                        className="transition hover:text-forest"
                    >
                        hello@proxideck.com
                    </a>
                </div>
            </div>

            {/* Desktop: brand panel */}
            <aside className="relative hidden w-[46%] max-w-[720px] shrink-0 flex-col justify-between overflow-hidden bg-forest p-12 lg:flex">
                <ContourLines />

                <div className="relative flex justify-end">
                    <span className="flex items-center gap-1.5 rounded-full bg-white/8 px-3.5 py-1.5 text-xs font-semibold text-lime ring-1 ring-white/12">
                        <BadgeCheck className="size-3.5" /> ID-verified pros
                        only
                    </span>
                </div>

                <div
                    className="relative flex flex-col items-center"
                    aria-hidden
                >
                    <div className="flex w-[340px] -rotate-3 items-center gap-3.5 rounded-[22px] bg-white p-4.5 shadow-[0_30px_60px_-20px_rgba(0,0,0,0.55)]">
                        <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-forest">
                            <BrandMark className="size-7" onDark />
                        </span>
                        <span className="flex flex-1 flex-col">
                            <span className="text-[15px] font-bold text-ink">
                                Booking confirmed
                            </span>
                            <span className="text-[13px] text-moss">
                                Sat, 10:30 · Knotless braids
                            </span>
                        </span>
                        <span className="grid size-7 place-items-center rounded-full bg-lime text-forest">
                            <Check className="size-4" strokeWidth={3} />
                        </span>
                    </div>

                    <div className="-mt-2 ml-[170px] flex w-[250px] rotate-[4deg] flex-col gap-1.5 rounded-[20px] bg-lime px-4.5 py-4 shadow-[0_30px_60px_-20px_rgba(0,0,0,0.5)]">
                        <span className="flex gap-0.5">
                            {Array.from({ length: 5 }).map((_, index) => (
                                <Star
                                    key={index}
                                    className="size-4 fill-forest text-forest"
                                />
                            ))}
                        </span>
                        <span className="text-sm font-bold text-forest">
                            “Booked in under a minute.”
                        </span>
                    </div>

                    <div className="-mt-1 mr-[150px] flex w-[240px] -rotate-2 items-center gap-2.5 rounded-2xl bg-ink px-4 py-3 shadow-[0_24px_50px_-16px_rgba(0,0,0,0.5)] ring-1 ring-white/10">
                        <Lock className="size-4 text-lime" />
                        <span className="text-[13px] font-semibold text-white">
                            Prices upfront, no surprises
                        </span>
                    </div>
                </div>

                <div className="relative flex max-w-[480px] flex-col gap-4">
                    <h2 className="font-display text-[56px] leading-[0.9] text-white uppercase">
                        Book
                        <br />
                        your pro,
                        <br />
                        <span className="text-lime">your way.</span>
                    </h2>
                    <p className="text-[15px] leading-relaxed text-sage">
                        Real prices, real reviews and open slots from trusted
                        pros near you. Running a business? Proxideck fills your
                        calendar too.
                    </p>
                </div>
            </aside>
        </div>
    );
}
