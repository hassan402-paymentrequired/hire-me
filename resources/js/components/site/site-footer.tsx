import BrandLogo from '@/components/brand-logo';
import { SocialLinks } from '@/components/site/social-links';
import {
    about,
    becomeProvider,
    contact,
    faqs,
    privacyPolicy,
    terms,
} from '@/routes';
import explore from '@/routes/explore';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';

const linkGroups = [
    {
        title: 'Discover',
        links: [
            { label: 'Explore pros', href: explore.index().url },
            {
                label: 'Salons',
                href: explore.index({ query: { category: 'Salon' } }).url,
            },
            {
                label: 'Nails',
                href: explore.index({ query: { category: 'Nails' } }).url,
            },
            {
                label: 'Home services',
                href: explore.index({ query: { category: 'Home Services' } })
                    .url,
            },
        ],
    },
    {
        title: 'Business',
        links: [
            { label: 'List your business', href: becomeProvider().url },
            { label: 'FAQs', href: faqs().url },
        ],
    },
    {
        title: 'Company',
        links: [
            { label: 'About', href: about().url },
            { label: 'Contact', href: contact().url },
            { label: 'Terms', href: terms().url },
            { label: 'Privacy', href: privacyPolicy().url },
        ],
    },
];

export function SiteFooter() {
    return (
        <footer className="relative z-0 -mt-10 overflow-hidden bg-forest pt-10 font-heading text-[#E3EFE8] [@media(min-width:1024px)_and_(min-height:820px)]:sticky [@media(min-width:1024px)_and_(min-height:820px)]:bottom-0">
            <div className="mx-auto flex max-w-[1240px] flex-col gap-14 px-4 pt-16 sm:px-6 sm:pt-20">
                <div className="grid gap-12 lg:grid-cols-[1.1fr_1.4fr]">
                    <div className="flex flex-col gap-6">
                        <BrandLogo onDark className="self-start" />
                        <h2 className="font-display text-[40px] leading-[0.92] text-white uppercase sm:text-5xl">
                            Let&apos;s get
                            <br />
                            <span className="text-lime">you booked.</span>
                        </h2>
                        <div className="flex flex-wrap gap-3">
                            <Link
                                href={explore.index()}
                                className="flex h-13 items-center gap-2.5 rounded-full bg-lime px-6.5 font-bold text-forest transition hover:brightness-105"
                            >
                                Explore pros <ArrowRight className="size-4" />
                            </Link>
                            <Link
                                href={becomeProvider()}
                                className="flex h-13 items-center rounded-full border border-white/20 px-6.5 font-semibold text-white transition hover:bg-white/10"
                            >
                                List your business
                            </Link>
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-x-6 gap-y-10 sm:grid-cols-3">
                        {linkGroups.map((group) => (
                            <nav
                                key={group.title}
                                aria-label={group.title}
                                className="flex flex-col gap-3 text-[15px]"
                            >
                                <strong className="text-xs font-bold tracking-[0.18em] text-lime uppercase">
                                    {group.title}
                                </strong>
                                {group.links.map((link) => (
                                    <Link
                                        key={link.label}
                                        href={link.href}
                                        className="text-sage transition hover:text-white"
                                    >
                                        {link.label}
                                    </Link>
                                ))}
                            </nav>
                        ))}
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-5 border-t border-white/10 pt-6 text-[13px] text-sage">
                    <SocialLinks />
                    <span>
                        © {new Date().getFullYear()} Proxideck. All rights
                        reserved. Made in Lagos.
                    </span>
                </div>
            </div>

            <div
                aria-hidden
                className="pointer-events-none mt-6 -mb-[0.22em] text-center font-display text-[clamp(56px,13.5vw,230px)] leading-none tracking-[-0.03em] text-lime/10 uppercase select-none"
            >
                Proxideck
            </div>
        </footer>
    );
}
