import KeenIcon from '@/components/keen-icon';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/app-layout';
import { cn, copyTextToClipboard, toAbsoluteUrl } from '@/lib/utils';
import business from '@/routes/business';
import team from '@/routes/business/team';
import { BreadcrumbItem, SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { gooeyToast as toast } from 'goey-toast';
import { useRef, useState } from 'react';
import { TeamInviteDialog } from './components/team-invite-dialog';

interface TeamMember {
    id: string;
    user: {
        id: string;
        name: string;
        email: string;
    };
    role: 'admin' | 'staff';
    is_active: boolean;
    inviter: {
        id: string;
        name: string;
    } | null;
    invited_at: string | null;
    accepted_at: string | null;
    appointments_count: number;
}

interface Stats {
    active: number;
    total: number;
    invited: number;
    deactivated: number;
    staffs: number;
    admins: number;
}

interface Props {
    teamMembers: TeamMember[];
    stats: Stats;
    providerInvitationLink: string;
    filters: {
        search?: string;
        role?: string;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: business.dashboard().url,
    },
    {
        title: 'Team',
        href: team.index().url,
    },
];

export default function TeamIndex({
    teamMembers,
    stats,
    providerInvitationLink,
    filters,
}: Props) {
    const { auth } = usePage<SharedData>().props;
    const [deletingMember, setDeletingMember] = useState<TeamMember | null>(
        null,
    );
    const [inviteOptionsOpen, setInviteOptionsOpen] = useState(false);
    const [copiedInviteLink, setCopiedInviteLink] = useState(false);
    const [search, setSearch] = useState(filters?.search || '');
    const [role, setRole] = useState(filters?.role || '');
    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    const { delete: deleteMethod, processing } = useForm();

    const handleRoleUpdate = (member: TeamMember, newRole: string) => {
        router.put(
            business.team.update({ id: member.id }).url,
            { role: newRole },
            { preserveScroll: true },
        );
    };

    const handleToggleActive = (member: TeamMember) => {
        router.put(
            business.team.update({ id: member.id }).url,
            { is_active: !member.is_active },
            { preserveScroll: true },
        );
    };

    const handleDelete = (member: TeamMember) => {
        deleteMethod(business.team.destroy({ id: member.id }).url, {
            preserveScroll: true,
            onSuccess: () => {
                setDeletingMember(null);
            },
        });
    };

    const handleSearch = (value: string) => {
        setSearch(value);

        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        debounceRef.current = setTimeout(() => {
            router.get(
                team.index().url,
                { search: value, role },
                { preserveState: true, replace: true, preserveScroll: true },
            );
        }, 500);
    };

    const handleRoleChange = (nextRole: string) => {
        const normalizedRole = nextRole === 'all' ? '' : nextRole;

        setRole(normalizedRole);
        router.get(
            team.index().url,
            { search, role: normalizedRole },
            { preserveState: true, replace: true, preserveScroll: true },
        );
    };

    const handleCopyInviteLink = async () => {
        const link = toAbsoluteUrl(providerInvitationLink);
        const copied = link ? await copyTextToClipboard(link) : false;

        if (!copied) {
            toast.error('Couldn’t copy the link. Try again.');

            return;
        }

        toast.success('Invite link copied');
        setCopiedInviteLink(true);
        window.setTimeout(() => setCopiedInviteLink(false), 2000);
    };

    const card =
        'rounded-[20px] border border-forest/10 bg-card dark:border-white/10';
    const initials = (name: string) =>
        name
            .split(' ')
            .filter(Boolean)
            .slice(0, 2)
            .map((word) => word[0])
            .join('')
            .toUpperCase();

    const joinedLabel = (member: TeamMember) => {
        if (member.accepted_at) {
            return `Joined ${new Date(member.accepted_at).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' })}`;
        }

        return member.invited_at
            ? `Invited ${new Date(member.invited_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}`
            : '—';
    };

    const statusOf = (member: TeamMember) =>
        !member.accepted_at
            ? {
                  label: 'Invited',
                  className:
                      'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
              }
            : member.is_active
              ? {
                    label: 'Active',
                    className:
                        'bg-mint text-leaf dark:bg-forest dark:text-lime',
                }
              : {
                    label: 'Deactivated',
                    className: 'bg-muted text-muted-foreground',
                };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Team Members" />

            <div className="flex flex-col gap-[22px] p-4 md:p-6">
                <header className="flex flex-wrap items-end gap-3">
                    <div className="flex flex-[1_1_300px] flex-col gap-1">
                        <span className="text-[13px] text-muted-foreground">
                            Business
                        </span>
                        <h1 className="font-[Sora] text-[28px] font-bold tracking-[-0.02em] text-foreground">
                            Team members
                        </h1>
                        <span className="text-sm text-muted-foreground">
                            Invite people to take bookings under your business.
                        </span>
                    </div>
                    <div className="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
                        <button
                            type="button"
                            onClick={handleCopyInviteLink}
                            disabled={!providerInvitationLink}
                            className="flex h-11 items-center justify-center gap-2 rounded-xl border border-forest/15 bg-card px-4 text-sm font-semibold text-foreground hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50 dark:border-white/15"
                        >
                            <KeenIcon name="copy" className="text-lg" />
                            {copiedInviteLink
                                ? 'Link copied'
                                : 'Copy invite link'}
                        </button>
                        <button
                            type="button"
                            onClick={() => setInviteOptionsOpen(true)}
                            className="flex h-11 items-center justify-center gap-2 rounded-xl bg-forest px-[18px] text-sm font-semibold text-white hover:bg-forest/90 dark:bg-lime dark:text-forest"
                        >
                            <KeenIcon name="plus" className="text-lg" />
                            Invite member
                        </button>
                    </div>
                </header>

                {stats.total > 0 && (
                    <div className="flex flex-wrap items-center gap-2 text-[13px]">
                        <span className="rounded-full bg-mint px-3 py-1.5 font-bold text-forest dark:bg-forest dark:text-lime">
                            {stats.total}{' '}
                            {stats.total === 1 ? 'member' : 'members'}
                        </span>
                        <span className="rounded-full bg-muted px-3 py-1.5 font-semibold text-foreground">
                            {stats.active} active
                        </span>
                        {stats.invited > 0 && (
                            <span className="rounded-full bg-amber-50 px-3 py-1.5 font-semibold text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                                {stats.invited} waiting to join
                            </span>
                        )}
                        <span className="rounded-full bg-muted px-3 py-1.5 font-semibold text-muted-foreground">
                            {stats.admins}{' '}
                            {stats.admins === 1 ? 'admin' : 'admins'} ·{' '}
                            {stats.staffs} staff
                        </span>
                    </div>
                )}

                {/* Members */}
                <section className={`${card} overflow-hidden`}>
                    <div className="flex flex-wrap items-center gap-3 p-3 md:px-[18px] md:py-3.5">
                        <div
                            role="tablist"
                            aria-label="Filter by role"
                            className="grid w-full grid-cols-3 gap-1 rounded-xl bg-muted p-1 sm:flex sm:w-auto"
                        >
                            {[
                                { value: '', label: 'All' },
                                { value: 'admin', label: 'Admins' },
                                { value: 'staff', label: 'Staff' },
                            ].map((option) => (
                                <button
                                    key={option.label}
                                    type="button"
                                    role="tab"
                                    aria-selected={role === option.value}
                                    onClick={() =>
                                        handleRoleChange(option.value || 'all')
                                    }
                                    className={
                                        role === option.value
                                            ? 'h-[38px] rounded-[9px] bg-forest px-3.5 text-[13px] font-bold text-white dark:bg-lime dark:text-forest'
                                            : 'h-[38px] rounded-[9px] px-3.5 text-[13px] font-bold text-muted-foreground hover:text-foreground'
                                    }
                                >
                                    {option.label}
                                </button>
                            ))}
                        </div>
                        <div className="hidden flex-1 sm:block" />
                        <label className="flex h-10 w-full items-center gap-2.5 rounded-[10px] bg-muted px-3 text-muted-foreground sm:w-auto sm:flex-[0_1_260px]">
                            <KeenIcon name="magnifier" className="text-base" />
                            <input
                                type="search"
                                aria-label="Search team"
                                placeholder="Search by name or email…"
                                value={search}
                                onChange={(e) => handleSearch(e.target.value)}
                                className="w-full border-0 bg-transparent text-sm text-foreground outline-none placeholder:text-muted-foreground"
                            />
                        </label>
                    </div>

                    <div className="hidden gap-4 border-t border-forest/[0.07] bg-muted/40 px-[22px] py-2.5 text-xs font-bold tracking-[0.06em] text-muted-foreground uppercase md:flex dark:border-white/10">
                        <span className="flex-[1_1_240px]">Member</span>
                        <span className="w-[90px]">Role</span>
                        <span className="w-[110px]">Status</span>
                        <span className="w-[110px]">Bookings</span>
                        <span className="w-[130px]">Joined</span>
                        <span className="w-10" />
                    </div>

                    {teamMembers.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 border-t border-forest/[0.07] py-14 text-center dark:border-white/10">
                            <KeenIcon
                                name="people"
                                className="text-3xl text-sage"
                            />
                            <span className="text-sm font-semibold text-foreground">
                                No team members yet
                            </span>
                            <span className="text-[13px] text-muted-foreground">
                                Share your invite link to add your first
                                teammate.
                            </span>
                        </div>
                    ) : (
                        <ul>
                            {teamMembers.map((member) => {
                                const status = statusOf(member);
                                const isSelf =
                                    String(member.user.id) ===
                                    String(auth.user.id);

                                return (
                                    <li
                                        key={member.id}
                                        className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2.5 border-t border-forest/[0.07] px-4 py-3.5 md:flex md:gap-4 md:px-[22px] dark:border-white/10"
                                    >
                                        <div className="flex min-w-0 items-center gap-3 md:flex-[1_1_240px]">
                                            <div
                                                className={cn(
                                                    'flex size-[42px] shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                                    member.role === 'admin'
                                                        ? 'bg-forest text-lime'
                                                        : 'bg-mint text-forest dark:bg-forest dark:text-lime',
                                                )}
                                            >
                                                {initials(member.user.name)}
                                            </div>
                                            <div className="flex min-w-0 flex-col gap-0.5">
                                                <span className="truncate text-[15px] font-bold text-foreground">
                                                    {member.user.name}
                                                    {isSelf && (
                                                        <span className="ml-1.5 text-xs font-semibold text-muted-foreground">
                                                            (you)
                                                        </span>
                                                    )}
                                                </span>
                                                <span className="truncate text-[13px] text-muted-foreground">
                                                    {member.user.email}
                                                </span>
                                            </div>
                                        </div>

                                        <div className="md:order-last">
                                            {isSelf ? (
                                                <span className="block md:w-10" />
                                            ) : (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <button
                                                            type="button"
                                                            aria-label={`Actions for ${member.user.name}`}
                                                            disabled={
                                                                processing
                                                            }
                                                            className="flex size-10 items-center justify-center rounded-[10px] border border-forest/12 text-muted-foreground hover:bg-muted dark:border-white/15"
                                                        >
                                                            <KeenIcon
                                                                name="dots-horizontal"
                                                                className="text-lg"
                                                            />
                                                        </button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                handleRoleUpdate(
                                                                    member,
                                                                    member.role ===
                                                                        'admin'
                                                                        ? 'staff'
                                                                        : 'admin',
                                                                )
                                                            }
                                                        >
                                                            <KeenIcon
                                                                name="shield-tick"
                                                                className="mr-2 text-sm"
                                                            />
                                                            {member.role ===
                                                            'admin'
                                                                ? 'Make staff'
                                                                : 'Make admin'}
                                                        </DropdownMenuItem>
                                                        {member.accepted_at && (
                                                            <DropdownMenuItem
                                                                onClick={() =>
                                                                    handleToggleActive(
                                                                        member,
                                                                    )
                                                                }
                                                            >
                                                                <KeenIcon
                                                                    name={
                                                                        member.is_active
                                                                            ? 'cross-circle'
                                                                            : 'check-circle'
                                                                    }
                                                                    className="mr-2 text-sm"
                                                                />
                                                                {member.is_active
                                                                    ? 'Deactivate'
                                                                    : 'Activate'}
                                                            </DropdownMenuItem>
                                                        )}
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                setDeletingMember(
                                                                    member,
                                                                )
                                                            }
                                                            className="text-destructive"
                                                        >
                                                            <KeenIcon
                                                                name="trash"
                                                                className="mr-2 text-sm"
                                                            />
                                                            Remove from team
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            )}
                                        </div>

                                        <div className="col-span-2 flex flex-wrap items-center gap-x-2 gap-y-1.5 pl-[54px] text-[13px] text-muted-foreground md:contents">
                                            <span className="md:w-[90px]">
                                                <span
                                                    className={cn(
                                                        'rounded-full px-2.5 py-1 text-xs font-bold',
                                                        member.role === 'admin'
                                                            ? 'bg-forest text-lime'
                                                            : 'bg-muted text-muted-foreground',
                                                    )}
                                                >
                                                    {member.role === 'admin'
                                                        ? 'Admin'
                                                        : 'Staff'}
                                                </span>
                                            </span>
                                            <span className="md:w-[110px]">
                                                <span
                                                    className={cn(
                                                        'rounded-full px-2.5 py-1 text-xs font-bold',
                                                        status.className,
                                                    )}
                                                >
                                                    {status.label}
                                                </span>
                                            </span>
                                            <span className="flex basis-full flex-wrap gap-x-2 md:contents">
                                                <span className="md:w-[110px]">
                                                    <b className="text-foreground">
                                                        {
                                                            member.appointments_count
                                                        }
                                                    </b>{' '}
                                                    {member.appointments_count ===
                                                    1
                                                        ? 'booking'
                                                        : 'bookings'}
                                                </span>
                                                <span className="md:w-[130px]">
                                                    <span
                                                        aria-hidden
                                                        className="mr-2 md:hidden"
                                                    >
                                                        ·
                                                    </span>
                                                    {joinedLabel(member)}
                                                </span>
                                            </span>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </section>
            </div>

            <TeamInviteDialog
                open={inviteOptionsOpen}
                onOpenChange={setInviteOptionsOpen}
            />

            {/* Remove confirmation */}
            <AlertDialog
                open={!!deletingMember}
                onOpenChange={(open) => !open && setDeletingMember(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove team member?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {deletingMember?.user.name} will be removed from
                            your team and their appointments reassigned to you.
                            This can’t be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() =>
                                deletingMember && handleDelete(deletingMember)
                            }
                            className="bg-destructive hover:bg-destructive/90"
                        >
                            {processing ? 'Removing…' : 'Remove'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AppLayout>
    );
}
