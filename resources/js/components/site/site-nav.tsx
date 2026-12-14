import BrandLogo from '@/components/brand-logo';
import { NotificationBell } from '@/components/notification-bell';
import { accountDropdownPanelClass } from '@/components/site/account-menu-nav';
import { SocialLinks } from '@/components/site/social-links';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { becomeProvider, contact, home, login, register } from '@/routes';
import business from '@/routes/business';
import client from '@/routes/client';
import explore from '@/routes/explore';
import favourites from '@/routes/favourites';
import wallet from '@/routes/wallet';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, ChevronDown, Menu, Wallet, X } from 'lucide-react';

export type SiteNavVariant = 'light' | 'dark';

interface NavLink {
    title: string;
    href: string;
}

export function SiteNav({ variant = 'light' }: { variant?: SiteNavVariant }) {
    const { auth, features } = usePage<SharedData>().props;
    const user = auth?.user;
    const getInitials = useInitials();
    const isDark = variant === 'dark';

    const links: NavLink[] = user
        ? [
              { title: 'Explore', href: explore.index().url },
              { title: 'My bookings', href: client.bookings.index().url },
              { title: 'Favourites', href: favourites.index().url },
          ]
        : [
              { title: 'Explore', href: explore.index().url },
              { title: 'For business', href: becomeProvider().url },
              ...(features?.subscriptions
                  ? [{ title: 'Pricing', href: `${home().url}#pricing` }]
                  : []),
              { title: 'Help', href: contact().url },
          ];

    const textColor = isDark ? 'text-white' : 'text-ink';
    const outline = isDark ? 'border-white/35' : 'border-[#DDE3DE]';

    return (
        <header
            className={cn(
                'relative z-20 w-full font-heading',
                isDark ? 'bg-transparent' : 'border-b border-line bg-white',
            )}
        >
            <div className="mx-auto flex max-w-[1240px] items-center gap-7 px-4 py-4 sm:px-6">
                <Link
                    href={home()}
                    aria-label="Proxideck home"
                    className="shrink-0"
                >
                    <BrandLogo onDark={isDark} />
                </Link>

                <nav
                    aria-label="Main"
                    className="hidden items-center gap-1 lg:flex"
                >
                    {links.map((link) => (
                        <Link
                            key={link.title}
                            href={link.href}
                            prefetch
                            className={cn(
                                'rounded-full px-3.5 py-2.5 text-[15px] font-medium hover:opacity-75',
                                textColor,
                            )}
                        >
                            {link.title}
                        </Link>
                    ))}
                </nav>

                <div className="ml-auto flex items-center gap-2.5">
                    {user ? (
                        <>
                            {user.can_access_provider_workspace && (
                                <Link
                                    href={business.dashboard()}
                                    className={cn(
                                        'hidden rounded-full border px-4 py-2.5 text-sm font-semibold md:block',
                                        outline,
                                        textColor,
                                    )}
                                >
                                    Business dashboard
                                </Link>
                            )}
                            {user.wallet && (
                                <Link
                                    href={wallet.index()}
                                    className={cn(
                                        'hidden h-11 items-center gap-2 rounded-full border pr-3.5 pl-1.5 text-[15px] font-bold sm:flex',
                                        outline,
                                        textColor,
                                    )}
                                >
                                    <span className="grid size-8 place-items-center rounded-full bg-lime">
                                        <Wallet className="size-4 text-forest" />
                                    </span>
                                    ₦
                                    {user.wallet.available_balance.toLocaleString()}
                                </Link>
                            )}
                            <div
                                className={cn(
                                    'rounded-full',
                                    isDark && '[&_button]:text-white',
                                )}
                            >
                                <NotificationBell />
                            </div>
                            <DropdownMenu>
                                <DropdownMenuTrigger
                                    className={cn(
                                        'flex h-11 items-center gap-2 rounded-full border pr-3 pl-1 text-[15px] font-semibold',
                                        outline,
                                        textColor,
                                    )}
                                >
                                    <Avatar className="size-9 border-2 border-lime">
                                        <AvatarImage
                                            src={user.avatar ?? undefined}
                                            alt={user.name}
                                        />
                                        <AvatarFallback className="bg-forest text-xs font-bold text-lime">
                                            {getInitials(user.name)}
                                        </AvatarFallback>
                                    </Avatar>
                                    <span className="hidden sm:inline">
                                        {user.name.split(' ')[0]}
                                    </span>
                                    <ChevronDown className="size-3.5" />
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    sideOffset={10}
                                    className={accountDropdownPanelClass}
                                >
                                    <UserMenuContent user={user} />
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </>
                    ) : (
                        <div className="hidden items-center gap-2 sm:flex">
                            <Link
                                href={login()}
                                className={cn(
                                    'rounded-full border px-4.5 py-2.5 text-[15px] font-semibold',
                                    outline,
                                    textColor,
                                )}
                            >
                                Log in
                            </Link>
                            <Link
                                href={register()}
                                className="rounded-full bg-lime px-5 py-2.5 text-[15px] font-bold text-forest"
                            >
                                Sign up
                            </Link>
                        </div>
                    )}

                    <Sheet>
                        <SheetTrigger
                            className={cn(
                                'grid size-11 place-items-center rounded-full border lg:hidden',
                                outline,
                                textColor,
                            )}
                            aria-label="Open menu"
                        >
                            <Menu className="size-5" />
                        </SheetTrigger>
                        <SheetContent
                            side="top"
                            className="max-h-[100dvh] gap-0 overflow-y-auto rounded-b-[32px] border-0 bg-forest p-0 font-heading text-white shadow-[0_30px_60px_-20px_rgba(0,0,0,0.5)] [&>button:last-child]:hidden"
                        >
                            <SheetTitle className="sr-only">Menu</SheetTitle>
                            <div className="flex items-center justify-between px-4 py-4">
                                <SheetClose asChild>
                                    <Link
                                        href={home()}
                                        aria-label="Proxideck home"
                                    >
                                        <BrandLogo onDark />
                                    </Link>
                                </SheetClose>
                                <SheetClose
                                    className="grid size-11 place-items-center rounded-full bg-lime text-forest transition hover:brightness-105"
                                    aria-label="Close menu"
                                >
                                    <X className="size-5" />
                                </SheetClose>
                            </div>

                            <nav
                                aria-label="Mobile"
                                className="flex flex-col px-4 pt-4"
                            >
                                {links.map((link, index) => (
                                    <SheetClose asChild key={link.title}>
                                        <Link
                                            href={link.href}
                                            className="group flex items-center justify-between border-b border-white/10 py-4"
                                        >
                                            <span className="flex items-baseline gap-3">
                                                <span className="text-xs font-bold text-lime/70">
                                                    0{index + 1}
                                                </span>
                                                <span className="font-display text-[34px] leading-none uppercase transition group-hover:text-lime">
                                                    {link.title}
                                                </span>
                                            </span>
                                            <ArrowUpRight className="size-6 text-lime transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                                        </Link>
                                    </SheetClose>
                                ))}
                                {user?.wallet && (
                                    <SheetClose asChild>
                                        <Link
                                            href={wallet.index()}
                                            className="mt-5 flex items-center justify-between rounded-2xl bg-white/8 px-4 py-3.5"
                                        >
                                            <span className="flex items-center gap-3 font-semibold">
                                                <span className="grid size-9 place-items-center rounded-full bg-lime">
                                                    <Wallet className="size-4 text-forest" />
                                                </span>
                                                Wallet
                                            </span>
                                            <span className="font-bold">
                                                ₦
                                                {user.wallet.available_balance.toLocaleString()}
                                            </span>
                                        </Link>
                                    </SheetClose>
                                )}
                                {user?.can_access_provider_workspace && (
                                    <SheetClose asChild>
                                        <Link
                                            href={business.dashboard()}
                                            className="mt-3 flex h-13 items-center justify-center rounded-full border border-white/20 font-semibold"
                                        >
                                            Business dashboard
                                        </Link>
                                    </SheetClose>
                                )}
                            </nav>

                            {!user && (
                                <div className="grid grid-cols-2 gap-2.5 px-4 pt-7">
                                    <SheetClose asChild>
                                        <Link
                                            href={login()}
                                            className="flex h-13 items-center justify-center rounded-full border border-white/20 font-semibold"
                                        >
                                            Log in
                                        </Link>
                                    </SheetClose>
                                    <SheetClose asChild>
                                        <Link
                                            href={register()}
                                            className="flex h-13 items-center justify-center rounded-full bg-lime font-bold text-forest"
                                        >
                                            Sign up
                                        </Link>
                                    </SheetClose>
                                </div>
                            )}

                            <div className="flex items-center justify-between px-4 pt-8 pb-7">
                                <span className="text-sm text-sage">
                                    Book your pro, your way.
                                </span>
                                <SocialLinks />
                            </div>
                        </SheetContent>
                    </Sheet>
                </div>
            </div>
        </header>
    );
}
