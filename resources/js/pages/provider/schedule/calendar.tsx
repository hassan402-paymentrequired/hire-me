import KeenIcon from '@/components/keen-icon';
import { Calendar as DatePicker } from '@/components/ui/calendar';
import AppLayout from '@/layouts/app-layout';
import {
    type DaySchedule,
    formatHour,
    type Holiday,
    toHours,
    WEEK_DAYS,
    type WeeklySchedule,
} from '@/lib/schedule';
import { cn } from '@/lib/utils';
import providerAppointments from '@/routes/provider/appointments';
import schedule from '@/routes/schedule';
import { type Appointment, type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    addDays,
    addWeeks,
    format,
    isSameDay,
    isSameWeek,
    parseISO,
    startOfWeek,
} from 'date-fns';
import { Popover } from 'radix-ui';
import { useEffect, useMemo, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Schedule', href: schedule.calendar.index().url },
    { title: 'Calendar', href: schedule.calendar.index().url },
];

interface CalendarProps {
    appointments: Appointment[];
    currentWeekStart?: string;
    businessHours?: WeeklySchedule | null;
    holidays?: Holiday[];
    bookedDays?: string[];
}

interface TimeRange {
    start: number;
    end: number;
}

const ROW_HEIGHT = 64;
const WEEK_OPTIONS = { weekStartsOn: 1 } as const;

const STATUS: Record<
    string,
    {
        label: string;
        block: string;
        swatch: string;
        pill: string;
        bar: string;
    }
> = {
    pending: {
        label: 'Needs confirming',
        block: 'border-dashed border-amber-400 bg-amber-50 text-ink dark:border-amber-400/60 dark:bg-amber-950/30 dark:text-white',
        swatch: 'border-dashed border-amber-400 bg-amber-50',
        pill: 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
        bar: 'bg-amber-400',
    },
    confirmed: {
        label: 'Confirmed',
        block: 'border-forest/25 bg-mint text-ink dark:border-lime/30 dark:bg-forest dark:text-white',
        swatch: 'border-forest/25 bg-mint',
        pill: 'bg-mint text-leaf dark:bg-forest dark:text-lime',
        bar: 'bg-leaf dark:bg-lime',
    },
    pending_completion: {
        label: 'Awaiting client',
        block: 'border-forest bg-forest text-white dark:border-lime/40',
        swatch: 'border-forest bg-forest',
        pill: 'bg-forest text-lime',
        bar: 'bg-forest dark:bg-lime',
    },
    completed: {
        label: 'Completed',
        block: 'border-border bg-muted text-muted-foreground',
        swatch: 'border-border bg-muted',
        pill: 'bg-muted text-muted-foreground',
        bar: 'bg-muted-foreground/40',
    },
    cancelled: {
        label: 'Cancelled',
        block: 'border-red-200 bg-red-50/70 text-red-700 line-through opacity-70 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300',
        swatch: 'border-red-200 bg-red-50',
        pill: 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300',
        bar: 'bg-red-300',
    },
};

const hatch =
    'bg-[repeating-linear-gradient(135deg,rgba(14,59,46,0.07)_0_6px,transparent_6px_12px)] dark:bg-[repeating-linear-gradient(135deg,rgba(255,255,255,0.06)_0_6px,transparent_6px_12px)]';

const cardClass =
    'rounded-[20px] border border-forest/10 bg-card dark:border-white/10';

const naira = (value: number) => `₦${Math.round(value).toLocaleString()}`;

const hoursOf = (date: Date) => date.getHours() + date.getMinutes() / 60;

const startOf = (appointment: Appointment) => parseISO(appointment.start_time);

const endOf = (appointment: Appointment) =>
    appointment.end_time
        ? parseISO(appointment.end_time)
        : new Date(startOf(appointment).getTime() + 60 * 60 * 1000);

const clientName = (appointment: Appointment) =>
    appointment.client?.name || appointment.client_name || 'Guest client';

const serviceName = (appointment: Appointment) =>
    appointment.services
        ?.map((service) => service.name)
        .filter(Boolean)
        .join(', ') ||
    appointment.service?.name ||
    '';

const timeRange = (start: Date, end: Date) =>
    `${format(start, 'h:mm')} – ${format(end, 'h:mm a')}`;

const appointmentHref = (appointment: Appointment) =>
    providerAppointments.show(appointment.id ?? '').url;

const statusOf = (appointment: Appointment) =>
    STATUS[appointment.status] ?? STATUS.confirmed;

/** Place overlapping appointments side by side. */
function layoutDay(items: Appointment[]) {
    const sorted = [...items].sort(
        (a, b) => startOf(a).getTime() - startOf(b).getTime(),
    );
    const laneEnds: number[] = [];
    const placed = sorted.map((appointment) => {
        const start = startOf(appointment).getTime();
        let lane = laneEnds.findIndex((laneEnd) => laneEnd <= start);

        if (lane === -1) {
            lane = laneEnds.length;
            laneEnds.push(endOf(appointment).getTime());
        } else {
            laneEnds[lane] = endOf(appointment).getTime();
        }

        return { appointment, lane };
    });

    return placed.map((item) => ({
        ...item,
        lanes: Math.max(laneEnds.length, 1),
    }));
}

interface DayInfo {
    date: Date;
    appointments: Appointment[];
    isClosed: boolean;
    closedLabel: string;
    open: TimeRange | null;
    breaks: TimeRange[];
}

function useNow() {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 60_000);

        return () => clearInterval(timer);
    }, []);

    return now;
}

function Legend() {
    return (
        <div className="hidden flex-wrap items-center gap-x-4 gap-y-2 text-xs text-muted-foreground lg:flex">
            {['pending', 'confirmed', 'pending_completion', 'completed'].map(
                (status) => (
                    <span key={status} className="flex items-center gap-1.5">
                        <span
                            className={cn(
                                'size-3.5 rounded-[4px] border',
                                STATUS[status].swatch,
                            )}
                        />
                        {STATUS[status].label}
                    </span>
                ),
            )}
            <span className="flex items-center gap-1.5">
                <span
                    className={cn(
                        'size-3.5 rounded-[4px] border border-forest/25',
                        hatch,
                    )}
                />
                Break
            </span>
            <span className="flex items-center gap-1.5">
                <span className="size-3.5 rounded-[4px] border border-forest/15 bg-muted" />
                Closed
            </span>
        </div>
    );
}

function WeekGrid({
    days,
    firstHour,
    lastHour,
    now,
}: {
    days: DayInfo[];
    firstHour: number;
    lastHour: number;
    now: Date;
}) {
    const gridHeight = (lastHour - firstHour) * ROW_HEIGHT;
    const yFor = (hour: number) => (hour - firstHour) * ROW_HEIGHT;
    const hourCount = lastHour - firstHour;

    return (
        <section className={cn(cardClass, 'hidden overflow-hidden lg:block')}>
            <div className="flex border-b border-forest/[0.08] dark:border-white/10">
                <div className="w-16 shrink-0" />
                {days.map((day) => {
                    const isToday = isSameDay(day.date, now);
                    const count = day.appointments.filter(
                        (appointment) => appointment.status !== 'cancelled',
                    ).length;

                    return (
                        <div
                            key={day.date.toISOString()}
                            className="flex min-w-0 flex-1 items-center justify-center gap-2 border-l border-forest/[0.07] px-2 py-3 dark:border-white/10"
                        >
                            <span
                                className={cn(
                                    'text-xs font-semibold',
                                    isToday
                                        ? 'text-forest dark:text-lime'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {format(day.date, 'EEE')}
                            </span>
                            <span
                                className={cn(
                                    'flex size-8 items-center justify-center rounded-full font-[Sora] text-[15px] font-bold',
                                    isToday
                                        ? 'bg-forest text-lime dark:bg-lime dark:text-forest'
                                        : 'text-foreground',
                                )}
                            >
                                {format(day.date, 'd')}
                            </span>
                            {count > 0 && (
                                <span className="rounded-full bg-mint px-1.5 text-[11px] font-bold text-leaf dark:bg-forest dark:text-lime">
                                    {count}
                                </span>
                            )}
                        </div>
                    );
                })}
            </div>

            <div className="flex pt-3 pb-2">
                <div className="w-16 shrink-0">
                    {Array.from({ length: hourCount }, (_, index) => (
                        <div
                            key={index}
                            className="-translate-y-[7px] pr-3 text-right text-[11px] text-muted-foreground"
                            style={{ height: ROW_HEIGHT }}
                        >
                            {formatHour(firstHour + index)}
                        </div>
                    ))}
                </div>

                {days.map((day) => {
                    const isToday = isSameDay(day.date, now);

                    return (
                        <div
                            key={day.date.toISOString()}
                            className="relative min-w-0 flex-1 border-l border-forest/[0.07] dark:border-white/10"
                            style={{ height: gridHeight }}
                        >
                            {Array.from(
                                { length: hourCount + 1 },
                                (_, line) => (
                                    <div
                                        key={line}
                                        className="absolute inset-x-0 h-px bg-forest/[0.06] dark:bg-white/[0.06]"
                                        style={{ top: line * ROW_HEIGHT }}
                                    />
                                ),
                            )}

                            {day.isClosed ? (
                                <div className="absolute inset-0 flex items-start justify-center bg-muted/70 pt-5">
                                    <span className="max-w-[90%] truncate rounded-full bg-card px-2.5 py-1 text-[11px] font-bold text-muted-foreground shadow-sm">
                                        {day.closedLabel}
                                    </span>
                                </div>
                            ) : (
                                <>
                                    {day.open && (
                                        <>
                                            <div
                                                className="absolute inset-x-0 top-0 bg-muted/70"
                                                style={{
                                                    height: Math.max(
                                                        yFor(day.open.start),
                                                        0,
                                                    ),
                                                }}
                                            />
                                            <div
                                                className="absolute inset-x-0 bottom-0 bg-muted/70"
                                                style={{
                                                    top: Math.min(
                                                        yFor(day.open.end),
                                                        gridHeight,
                                                    ),
                                                }}
                                            />
                                        </>
                                    )}
                                    {day.breaks.map((item, index) => {
                                        const height =
                                            (item.end - item.start) *
                                            ROW_HEIGHT;

                                        return (
                                            <div
                                                key={index}
                                                className={cn(
                                                    'absolute inset-x-0 flex items-start justify-center overflow-hidden pt-1.5',
                                                    hatch,
                                                )}
                                                style={{
                                                    top: yFor(item.start),
                                                    height,
                                                }}
                                            >
                                                {height >= 28 && (
                                                    <span className="truncate px-1 text-[11px] font-semibold text-muted-foreground">
                                                        Break
                                                    </span>
                                                )}
                                            </div>
                                        );
                                    })}
                                </>
                            )}

                            {layoutDay(day.appointments).map(
                                ({ appointment, lane, lanes }) => {
                                    const start = startOf(appointment);
                                    const end = endOf(appointment);
                                    const height = Math.max(
                                        (hoursOf(end) - hoursOf(start)) *
                                            ROW_HEIGHT -
                                            3,
                                        24,
                                    );
                                    const service = serviceName(appointment);

                                    return (
                                        <Link
                                            key={appointment.id}
                                            href={appointmentHref(appointment)}
                                            title={`${timeRange(start, end)} · ${clientName(appointment)}${service ? ` · ${service}` : ''}`}
                                            className={cn(
                                                'absolute z-10 flex flex-col overflow-hidden rounded-[10px] border px-2 py-1 text-left transition-shadow hover:z-20 hover:shadow-md',
                                                statusOf(appointment).block,
                                            )}
                                            style={{
                                                top:
                                                    (hoursOf(start) -
                                                        firstHour) *
                                                        ROW_HEIGHT +
                                                    1,
                                                height,
                                                left: `calc(${(lane / lanes) * 100}% + 3px)`,
                                                width: `calc(${100 / lanes}% - 6px)`,
                                            }}
                                            prefetch
                                        >
                                            {height < 40 ? (
                                                <span className="truncate text-[11px] leading-[18px] font-bold">
                                                    {format(start, 'h:mm')}{' '}
                                                    <span className="font-semibold">
                                                        {clientName(
                                                            appointment,
                                                        )}
                                                    </span>
                                                </span>
                                            ) : (
                                                <>
                                                    <span className="truncate text-xs font-bold">
                                                        {clientName(
                                                            appointment,
                                                        )}
                                                    </span>
                                                    <span className="truncate text-[11px] opacity-75">
                                                        {timeRange(start, end)}
                                                    </span>
                                                    {height >= 62 &&
                                                        service && (
                                                            <span className="truncate text-[11px] opacity-75">
                                                                {service}
                                                            </span>
                                                        )}
                                                </>
                                            )}
                                        </Link>
                                    );
                                },
                            )}

                            {isToday &&
                                hoursOf(now) >= firstHour &&
                                hoursOf(now) <= lastHour && (
                                    <div
                                        className="pointer-events-none absolute right-0 -left-px z-30 h-0.5 bg-amber-500"
                                        style={{ top: yFor(hoursOf(now)) }}
                                    >
                                        <span className="absolute -top-[4px] -left-[5px] size-2.5 rounded-full bg-amber-500" />
                                    </div>
                                )}
                        </div>
                    );
                })}
            </div>
        </section>
    );
}

function DayAgenda({ day, now }: { day: DayInfo; now: Date }) {
    const items = [
        ...day.appointments.map((appointment) => ({
            kind: 'appointment' as const,
            sortKey: hoursOf(startOf(appointment)),
            appointment,
        })),
        ...day.breaks.map((item) => ({
            kind: 'break' as const,
            sortKey: item.start,
            item,
        })),
    ].sort((a, b) => a.sortKey - b.sortKey);
    const hasAppointments = day.appointments.length > 0;
    const isToday = isSameDay(day.date, now);

    return (
        <section className={cn(cardClass, 'flex flex-col gap-3 p-4 lg:hidden')}>
            <div className="flex items-baseline justify-between gap-3">
                <h2 className="font-[Sora] text-base font-semibold text-foreground">
                    {isToday ? 'Today' : format(day.date, 'EEEE')}
                    <span className="ml-1.5 text-sm font-normal text-muted-foreground">
                        {format(day.date, 'd MMMM')}
                    </span>
                </h2>
                <span className="text-xs text-muted-foreground">
                    {day.isClosed
                        ? day.closedLabel
                        : day.open
                          ? `Open ${formatHour(day.open.start)} – ${formatHour(day.open.end)}`
                          : ''}
                </span>
            </div>

            {day.isClosed && !hasAppointments ? (
                <div className="flex flex-col items-center gap-1 rounded-[14px] bg-muted/70 px-4 py-8 text-center">
                    <span className="text-sm font-bold text-foreground">
                        {day.closedLabel}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        Clients can't book you on this day.
                    </span>
                </div>
            ) : !hasAppointments ? (
                <div className="flex flex-col items-center gap-1 rounded-[14px] border border-dashed border-forest/15 px-4 py-8 text-center dark:border-white/15">
                    <span className="text-sm font-bold text-foreground">
                        No bookings
                    </span>
                    <span className="text-xs text-muted-foreground">
                        {day.breaks.length > 0
                            ? `Break ${day.breaks
                                  .map(
                                      (item) =>
                                          `${formatHour(item.start)} – ${formatHour(item.end)}`,
                                  )
                                  .join(', ')}. The rest of the day is open.`
                            : 'Your whole day is open for clients.'}
                    </span>
                </div>
            ) : (
                <ul className="flex flex-col gap-2">
                    {items.map((entry, index) =>
                        entry.kind === 'break' ? (
                            <li
                                key={`break-${index}`}
                                className={cn(
                                    'flex items-center gap-3 rounded-[12px] px-3 py-2 text-xs font-semibold text-muted-foreground',
                                    hatch,
                                )}
                            >
                                <span className="w-[76px] shrink-0 whitespace-nowrap">
                                    {formatHour(entry.item.start)}
                                </span>
                                Break until {formatHour(entry.item.end)}
                            </li>
                        ) : (
                            <li key={entry.appointment.id}>
                                <AgendaItem appointment={entry.appointment} />
                            </li>
                        ),
                    )}
                </ul>
            )}
        </section>
    );
}

function AgendaItem({ appointment }: { appointment: Appointment }) {
    const start = startOf(appointment);
    const end = endOf(appointment);
    const status = statusOf(appointment);
    const service = serviceName(appointment);

    return (
        <Link
            href={appointmentHref(appointment)}
            className="flex items-center gap-3 rounded-[14px] border border-forest/[0.08] p-3 transition-colors hover:bg-paper dark:border-white/10 dark:hover:bg-white/[0.04]"
            prefetch
        >
            <div className="flex w-[76px] shrink-0 flex-col whitespace-nowrap">
                <span className="font-[Sora] text-sm font-bold text-foreground">
                    {format(start, 'h:mm a')}
                </span>
                <span className="text-[11px] text-muted-foreground">
                    to {format(end, 'h:mm a')}
                </span>
            </div>
            <span
                className={cn('w-1 self-stretch rounded-full', status.bar)}
                aria-hidden="true"
            />
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span
                    className={cn(
                        'truncate text-sm font-bold text-foreground',
                        appointment.status === 'cancelled' && 'line-through',
                    )}
                >
                    {clientName(appointment)}
                </span>
                {service && (
                    <span className="truncate text-xs text-muted-foreground">
                        {service}
                    </span>
                )}
            </div>
            <span
                className={cn(
                    'shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold whitespace-nowrap',
                    status.pill,
                )}
            >
                {status.label}
            </span>
        </Link>
    );
}

export default function Calendar({
    appointments,
    currentWeekStart,
    businessHours,
    holidays = [],
    bookedDays = [],
}: CalendarProps) {
    const now = useNow();
    const [isPickerOpen, setIsPickerOpen] = useState(false);
    const [pickerMonth, setPickerMonth] = useState<Date>(() => new Date());
    const weekStart = useMemo(
        () =>
            startOfWeek(
                currentWeekStart ? parseISO(currentWeekStart) : new Date(),
                WEEK_OPTIONS,
            ),
        [currentWeekStart],
    );
    const [selectedDay, setSelectedDay] = useState<Date>(() =>
        isSameWeek(now, weekStart, WEEK_OPTIONS) ? now : weekStart,
    );

    const goToWeek = (date: Date, daySelection?: Date) => {
        const start = startOfWeek(date, WEEK_OPTIONS);
        setSelectedDay(
            daySelection ??
                (isSameWeek(new Date(), start, WEEK_OPTIONS)
                    ? new Date()
                    : start),
        );
        router.reload({
            data: { start_date: format(start, 'yyyy-MM-dd') },
            only: ['appointments', 'currentWeekStart', 'bookedDays'],
            preserveState: true,
            preserveScroll: true,
        } as Parameters<typeof router.reload>[0]);
    };

    const days: DayInfo[] = useMemo(
        () =>
            Array.from({ length: 7 }, (_, index) => {
                const date = addDays(weekStart, index);
                const daySchedule: DaySchedule | undefined =
                    businessHours?.[WEEK_DAYS[index]];
                const holiday = holidays.find(
                    (item) => item.date === format(date, 'yyyy-MM-dd'),
                );
                const isClosed =
                    Boolean(businessHours && !daySchedule?.isOpen) ||
                    holiday?.type === 'closed';
                const shifts = daySchedule?.isOpen ? daySchedule.shifts : [];

                return {
                    date,
                    appointments: appointments.filter((appointment) =>
                        isSameDay(startOf(appointment), date),
                    ),
                    isClosed,
                    closedLabel: holiday?.name ?? 'Closed',
                    open: shifts.length
                        ? {
                              start: Math.min(
                                  ...shifts.map((shift) =>
                                      toHours(shift.start),
                                  ),
                              ),
                              end: Math.max(
                                  ...shifts.map((shift) => toHours(shift.end)),
                              ),
                          }
                        : null,
                    breaks: shifts.flatMap((shift) =>
                        (shift.breaks ?? []).map((item) => ({
                            start: toHours(item.start),
                            end: toHours(item.end),
                        })),
                    ),
                };
            }),
        [appointments, businessHours, holidays, weekStart],
    );

    // Show business hours, stretched to fit any booking outside them.
    const [firstHour, lastHour] = useMemo(() => {
        const openRanges = days.flatMap((day) =>
            day.open && !day.isClosed ? [day.open] : [],
        );
        let first = openRanges.length
            ? Math.floor(Math.min(...openRanges.map((range) => range.start)))
            : 8;
        let last = openRanges.length
            ? Math.ceil(Math.max(...openRanges.map((range) => range.end)))
            : 18;

        appointments.forEach((appointment) => {
            first = Math.min(first, Math.floor(hoursOf(startOf(appointment))));
            last = Math.max(last, Math.ceil(hoursOf(endOf(appointment))));
        });

        return [Math.max(first, 0), Math.min(Math.max(last, first + 4), 24)];
    }, [appointments, days]);

    const summary = useMemo(() => {
        const active = appointments.filter(
            (appointment) => appointment.status !== 'cancelled',
        );

        return {
            total: active.length,
            value: active.reduce(
                (total, appointment) => total + Number(appointment.price || 0),
                0,
            ),
            needsConfirming: appointments.filter(
                (appointment) => appointment.status === 'pending',
            ).length,
        };
    }, [appointments]);

    const selectedInfo =
        days.find((day) => isSameDay(day.date, selectedDay)) ?? days[0];
    const weekLabel = isSameWeek(weekStart, now, WEEK_OPTIONS)
        ? 'This week'
        : `${format(days[0].date, 'd MMM')} – ${format(days[6].date, 'd MMM')}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Calendar" />

            <div className="flex flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-col gap-0.5">
                        <h1 className="font-[Sora] text-[28px] font-bold tracking-[-0.02em] text-foreground">
                            Calendar
                        </h1>
                        <span className="text-[13px] text-muted-foreground">
                            {format(days[0].date, 'MMMM yyyy')}
                        </span>
                    </div>

                    <div className="flex w-full items-center gap-2 sm:w-auto">
                        <div className="flex flex-1 items-center rounded-xl border border-forest/15 bg-card p-1 sm:flex-none dark:border-white/15">
                            <button
                                type="button"
                                aria-label="Previous week"
                                onClick={() =>
                                    goToWeek(addWeeks(weekStart, -1))
                                }
                                className="flex size-9 items-center justify-center rounded-[9px] text-foreground hover:bg-muted"
                            >
                                <KeenIcon name="left" className="text-base" />
                            </button>
                            <Popover.Root
                                open={isPickerOpen}
                                onOpenChange={(open) => {
                                    setIsPickerOpen(open);

                                    if (open) {
                                        setPickerMonth(selectedDay);
                                    }
                                }}
                            >
                                <Popover.Trigger asChild>
                                    <button
                                        type="button"
                                        aria-haspopup="dialog"
                                        aria-expanded={isPickerOpen}
                                        className={cn(
                                            'flex flex-1 items-center justify-center gap-1.5 rounded-[9px] px-2 py-2 font-[Sora] text-sm font-semibold whitespace-nowrap text-foreground hover:bg-muted sm:min-w-[150px]',
                                            isPickerOpen && 'bg-muted',
                                        )}
                                    >
                                        <KeenIcon
                                            name="calendar"
                                            className="text-base text-muted-foreground"
                                        />
                                        {weekLabel}
                                    </button>
                                </Popover.Trigger>
                                <Popover.Portal>
                                    <Popover.Content
                                        align="center"
                                        sideOffset={8}
                                        collisionPadding={12}
                                        className="z-50 rounded-2xl border border-forest/10 bg-card p-2 shadow-[0_20px_50px_rgba(14,59,46,0.18)] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 dark:border-white/10"
                                    >
                                        <DatePicker
                                            mode="single"
                                            weekStartsOn={1}
                                            selected={selectedDay}
                                            month={pickerMonth}
                                            onMonthChange={setPickerMonth}
                                            modifiers={{
                                                thisWeek: {
                                                    from: weekStart,
                                                    to: addDays(weekStart, 6),
                                                },
                                                booked: bookedDays.map((day) =>
                                                    parseISO(day),
                                                ),
                                            }}
                                            modifiersClassNames={{
                                                thisWeek:
                                                    'bg-mint/70 dark:bg-forest/60',
                                                booked: 'after:absolute after:bottom-1 after:left-1/2 after:size-1 after:-translate-x-1/2 after:rounded-full after:bg-leaf dark:after:bg-lime',
                                            }}
                                            onSelect={(date) => {
                                                if (date) {
                                                    goToWeek(date, date);
                                                }

                                                setIsPickerOpen(false);
                                            }}
                                            className="bg-card [--cell-size:--spacing(9)] [&_[data-selected-single=true]]:bg-forest [&_[data-selected-single=true]]:text-white dark:[&_[data-selected-single=true]]:bg-lime dark:[&_[data-selected-single=true]]:text-forest"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => {
                                                goToWeek(
                                                    new Date(),
                                                    new Date(),
                                                );
                                                setIsPickerOpen(false);
                                            }}
                                            className="mt-1 h-9 w-full rounded-xl text-[13px] font-bold text-forest hover:bg-muted dark:text-lime"
                                        >
                                            Jump to today
                                        </button>
                                    </Popover.Content>
                                </Popover.Portal>
                            </Popover.Root>
                            <button
                                type="button"
                                aria-label="Next week"
                                onClick={() => goToWeek(addWeeks(weekStart, 1))}
                                className="flex size-9 items-center justify-center rounded-[9px] text-foreground hover:bg-muted"
                            >
                                <KeenIcon name="right" className="text-base" />
                            </button>
                        </div>
                        {!isSameWeek(weekStart, now, WEEK_OPTIONS) && (
                            <button
                                type="button"
                                onClick={() => goToWeek(new Date(), new Date())}
                                className="h-11 rounded-xl border border-forest/15 bg-card px-3.5 text-sm font-bold text-foreground hover:bg-muted dark:border-white/15"
                            >
                                Today
                            </button>
                        )}
                        <Link
                            href={schedule.appointments.index()}
                            className="flex h-11 items-center gap-2 rounded-xl bg-forest px-3.5 text-sm font-semibold text-white hover:bg-forest/90 dark:bg-lime dark:text-forest"
                            prefetch
                        >
                            <KeenIcon
                                name="row-horizontal"
                                className="text-lg"
                            />
                            <span className="hidden sm:inline">List view</span>
                        </Link>
                    </div>
                </header>

                {/* Week summary */}
                <div className="flex flex-wrap items-center gap-2">
                    <span className="rounded-full bg-mint px-3 py-1.5 text-[13px] font-bold text-forest dark:bg-forest dark:text-lime">
                        {summary.total}{' '}
                        {summary.total === 1 ? 'booking' : 'bookings'}
                    </span>
                    <span className="rounded-full bg-muted px-3 py-1.5 text-[13px] font-semibold text-foreground">
                        {naira(summary.value)} booked
                    </span>
                    {summary.needsConfirming > 0 && (
                        <Link
                            href={schedule.appointments.index({
                                query: { status: 'pending' },
                            })}
                            className="rounded-full bg-amber-50 px-3 py-1.5 text-[13px] font-bold text-amber-800 transition-colors hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-300"
                            prefetch
                        >
                            {summary.needsConfirming} need
                            {summary.needsConfirming === 1 ? 's' : ''}{' '}
                            confirming →
                        </Link>
                    )}
                </div>

                {/* Phones and tablets: pick a day, see its agenda */}
                <div className="grid grid-cols-7 gap-1.5 lg:hidden">
                    {days.map((day) => {
                        const isSelected = isSameDay(day.date, selectedDay);
                        const isToday = isSameDay(day.date, now);
                        const hasBookings = day.appointments.some(
                            (appointment) => appointment.status !== 'cancelled',
                        );

                        return (
                            <button
                                key={day.date.toISOString()}
                                type="button"
                                onClick={() => setSelectedDay(day.date)}
                                aria-pressed={isSelected}
                                className={cn(
                                    'flex flex-col items-center gap-1 rounded-[14px] py-2 transition-colors',
                                    isSelected
                                        ? 'bg-forest text-white dark:bg-lime dark:text-forest'
                                        : 'bg-card text-foreground hover:bg-muted',
                                    !isSelected &&
                                        isToday &&
                                        'ring-1 ring-forest/40 dark:ring-lime/50',
                                    day.isClosed && !isSelected && 'opacity-55',
                                )}
                            >
                                <span
                                    className={cn(
                                        'text-[11px] font-semibold',
                                        isSelected
                                            ? 'opacity-80'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {format(day.date, 'EEEEE')}
                                </span>
                                <span className="font-[Sora] text-base font-bold">
                                    {format(day.date, 'd')}
                                </span>
                                <span
                                    className={cn(
                                        'size-1.5 rounded-full',
                                        hasBookings
                                            ? isSelected
                                                ? 'bg-lime dark:bg-forest'
                                                : 'bg-leaf dark:bg-lime'
                                            : 'bg-transparent',
                                    )}
                                />
                            </button>
                        );
                    })}
                </div>

                <DayAgenda day={selectedInfo} now={now} />

                <WeekGrid
                    days={days}
                    firstHour={firstHour}
                    lastHour={lastHour}
                    now={now}
                />

                <Legend />
            </div>
        </AppLayout>
    );
}
