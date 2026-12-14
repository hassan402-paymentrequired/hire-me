/* eslint-disable @typescript-eslint/no-explicit-any */
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import business, { dashboard } from '@/routes/business';
import schedule from '@/routes/schedule';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import AppLogo from './app-logo';
import KeenIcon from './keen-icon';

const DashboardIcon = () => <KeenIcon name="home-2" className="text-base" />;
const CalendarIcon = () => (
    <KeenIcon name="calendar-tick" className="text-base" />
);
const AppointmentIcon = () => <KeenIcon name="parcel" className="text-base" />;
const BusinessHoursIcon = () => (
    <KeenIcon name="night-day" className="text-base" />
);
const AnalyticsIcon = () => (
    <KeenIcon name="chart-line" className="text-base" />
);
const ServicesIcon = () => <KeenIcon name="element-8" className="text-base" />;
const GalleryIcon = () => <KeenIcon name="picture" className="text-base" />;
const TeamIcon = () => <KeenIcon name="people" className="text-base" />;
const EarningsIcon = () => (
    <KeenIcon name="credit-cart" className="text-base" />
);
const BillingIcon = () => <KeenIcon name="bill" className="text-base" />;
const SettingsIcon = () => <KeenIcon name="setting" className="text-base" />;
const IntegrationIcon = () => (
    <KeenIcon name="technology-2" className="text-base" />
);
const MarketplaceIcon = () => <KeenIcon name="compass" className="text-base" />;

const footerNavItems: any[] = [
    {
        title: 'Go to marketplace',
        href: '/',
        icon: MarketplaceIcon,
    },
];

export function AppSidebar() {
    const { auth, features } = usePage<SharedData>().props;
    const isOwner = auth.user?.has_provider_setup ?? false;
    const subscriptionsEnabled = features?.subscriptions ?? false;
    const providerWidgetEnabled = features?.provider_widget ?? false;
    const onlinePaymentsEnabled = features?.online_payments ?? true;

    const mainNavItems: any[] = useMemo(
        () => [
            {
                name: 'Dashboard',
                links: [
                    {
                        title: 'Dashboard',
                        href: dashboard(),
                        icon: DashboardIcon,
                    },
                ],
            },
            {
                name: 'Schedule',
                links: [
                    {
                        title: 'Calendar',
                        href: schedule.calendar.index(),
                        icon: CalendarIcon,
                    },
                    {
                        title: 'Appointments',
                        href: schedule.appointments.index(),
                        icon: AppointmentIcon,
                    },
                ],
            },
            {
                name: 'Business',
                links: [
                    {
                        title: 'Business hours',
                        href: business.hours(),
                        icon: BusinessHoursIcon,
                    },
                    {
                        title: 'Analytics',
                        href: business.analytics(),
                        icon: AnalyticsIcon,
                        isLocked: false,
                    },
                    {
                        title: 'Services',
                        href: business.services(),
                        icon: ServicesIcon,
                    },
                    {
                        title: 'Gallery',
                        href: business.gallery.index(),
                        icon: GalleryIcon,
                        isLocked: false,
                    },
                    {
                        title: 'Team Members',
                        href: business.team.index(),
                        icon: TeamIcon,
                        isLocked: false,
                    },
                    ...(isOwner && onlinePaymentsEnabled
                        ? [
                              {
                                  title: 'Earnings',
                                  href: '/wallet/withdraw',
                                  icon: EarningsIcon,
                              },
                          ]
                        : []),
                    ...(subscriptionsEnabled
                        ? [
                              {
                                  title: 'Billing',
                                  href: business.billing(),
                                  icon: BillingIcon,
                              },
                          ]
                        : []),
                    {
                        title: 'Business Settings',
                        href: business.settings(),
                        icon: SettingsIcon,
                    },
                ],
            },
            {
                name: 'Integration',
                links: [
                    {
                        title: 'Booking Widget',
                        href: business.integration.index(),
                        icon: IntegrationIcon,
                        isLocked: !providerWidgetEnabled,
                    },
                ],
            },
        ],
        [
            isOwner,
            onlinePaymentsEnabled,
            providerWidgetEnabled,
            subscriptionsEnabled,
        ],
    );

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo variant="sidebar" />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
