import { AccountMenu, AccountTabs, type AccountSection } from '@/components/site/account-menu';
import GuestLayout from '@/layouts/guest-layout';
import { type ReactNode } from 'react';

interface AccountLayoutProps {
    active: AccountSection;
    title: string;
    description?: string;
    actions?: ReactNode;
    children: ReactNode;
}

export default function AccountLayout({ active, title, description, actions, children }: AccountLayoutProps) {
    return (
        <GuestLayout>
            <div className="sticky top-0 z-30 border-b border-line bg-white/90 py-3 backdrop-blur-md lg:hidden">
                <div className="mx-auto max-w-[1240px] px-4 sm:px-6">
                    <AccountTabs active={active} />
                </div>
            </div>

            <div className="mx-auto flex max-w-[1240px] flex-col gap-10 px-4 pt-8 pb-24 sm:px-6 lg:flex-row lg:gap-12 lg:pt-10">
                <aside className="hidden lg:block lg:w-[260px] lg:shrink-0">
                    <AccountMenu active={active} />
                </aside>

                <section className="flex min-w-0 flex-1 flex-col gap-7">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h1 className="font-display text-[36px] leading-[0.95] text-forest uppercase sm:text-5xl">{title}</h1>
                            {description && <p className="mt-2.5 text-base text-moss">{description}</p>}
                        </div>
                        {actions}
                    </div>
                    {children}
                </section>
            </div>
        </GuestLayout>
    );
}
