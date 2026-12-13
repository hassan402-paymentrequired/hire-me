import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import OnboardingLayout from '@/layouts/onboarding-layout';
import DayScheduleRow from '@/pages/provider/business/components/day-schedule-row';
import onboarding from '@/routes/onboarding';
import { router, useForm } from '@inertiajs/react';
import { AlertCircle, Copy } from 'lucide-react';
import React, { useState } from 'react';
import { getStepsWithStatus } from './onboarding-steps';

interface Shift {
    start: string;
    end: string;
    breaks: { start: string; end: string }[];
}

interface DaySchedule {
    isOpen: boolean;
    shifts: Shift[];
}

const DAYS = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
] as const;
type Day = (typeof DAYS)[number];

type WeekSchedule = Record<Day, DaySchedule>;

const defaultSchedule: WeekSchedule = {
    Monday: {
        isOpen: true,
        shifts: [{ start: '09:00', end: '17:00', breaks: [] }],
    },
    Tuesday: {
        isOpen: true,
        shifts: [{ start: '09:00', end: '17:00', breaks: [] }],
    },
    Wednesday: {
        isOpen: true,
        shifts: [{ start: '09:00', end: '17:00', breaks: [] }],
    },
    Thursday: {
        isOpen: true,
        shifts: [{ start: '09:00', end: '17:00', breaks: [] }],
    },
    Friday: {
        isOpen: true,
        shifts: [{ start: '09:00', end: '17:00', breaks: [] }],
    },
    Saturday: {
        isOpen: false,
        shifts: [{ start: '09:00', end: '17:00', breaks: [] }],
    },
    Sunday: {
        isOpen: false,
        shifts: [{ start: '09:00', end: '17:00', breaks: [] }],
    },
};

interface WorkHoursProps {
    schedule?: WeekSchedule | null;
}

export default function WorkHours({ schedule }: WorkHoursProps) {
    const { data, setData, post, processing, errors } = useForm({
        schedule: (schedule || defaultSchedule) as WeekSchedule,
    });

    const [applyAllFeedback, setApplyAllFeedback] = useState(false);

    // ── Handlers ──────────────────────────────────────────────────────────────

    const handleToggleDay = (day: Day) => {
        setData('schedule', {
            ...data.schedule,
            [day]: {
                ...data.schedule[day],
                isOpen: !data.schedule[day].isOpen,
            },
        });
    };

    const handleTimeChange = (
        day: Day,
        shiftIndex: number,
        field: string,
        value: any,
    ) => {
        setData('schedule', {
            ...data.schedule,
            [day]: {
                ...data.schedule[day],
                shifts: data.schedule[day].shifts.map((shift, idx) =>
                    idx === shiftIndex ? { ...shift, [field]: value } : shift,
                ),
            },
        });
    };

    const handleAddBreak = (day: Day, shiftIndex: number) => {
        setData('schedule', {
            ...data.schedule,
            [day]: {
                ...data.schedule[day],
                shifts: data.schedule[day].shifts.map((shift, idx) =>
                    idx === shiftIndex
                        ? {
                              ...shift,
                              breaks: [
                                  ...shift.breaks,
                                  { start: '12:00', end: '13:00' },
                              ],
                          }
                        : shift,
                ),
            },
        });
    };

    const handleRemoveBreak = (
        day: Day,
        shiftIndex: number,
        breakIndex: number,
    ) => {
        setData('schedule', {
            ...data.schedule,
            [day]: {
                ...data.schedule[day],
                shifts: data.schedule[day].shifts.map((shift, idx) =>
                    idx === shiftIndex
                        ? {
                              ...shift,
                              breaks: shift.breaks.filter(
                                  (_, bIdx) => bIdx !== breakIndex,
                              ),
                          }
                        : shift,
                ),
            },
        });
    };

    const handleBreakChange = (
        day: Day,
        shiftIndex: number,
        breakIndex: number,
        field: string,
        value: any,
    ) => {
        setData('schedule', {
            ...data.schedule,
            [day]: {
                ...data.schedule[day],
                shifts: data.schedule[day].shifts.map((shift, idx) =>
                    idx === shiftIndex
                        ? {
                              ...shift,
                              breaks: shift.breaks.map((breakTime, bIdx) =>
                                  bIdx === breakIndex
                                      ? { ...breakTime, [field]: value }
                                      : breakTime,
                              ),
                          }
                        : shift,
                ),
            },
        });
    };

    /**
     * Apply Monday's hours to all other open days — one click saves the user
     * from editing 4 more rows when they all share the same schedule.
     */
    const handleApplyToAll = () => {
        const mondayShifts = data.schedule['Monday'].shifts;
        const updated = { ...data.schedule };

        DAYS.forEach((day) => {
            if (day !== 'Monday' && updated[day].isOpen) {
                updated[day] = {
                    ...updated[day],
                    shifts: mondayShifts.map((s) => ({
                        ...s,
                        breaks: s.breaks.map((b) => ({ ...b })),
                    })),
                };
            }
        });

        setData('schedule', updated);

        // Brief visual feedback
        setApplyAllFeedback(true);
        setTimeout(() => setApplyAllFeedback(false), 2000);
    };

    // ── Submit / Skip ─────────────────────────────────────────────────────────

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(onboarding.workHours.store().url);
    };

    const skip = () => {
        post(onboarding.skip('work-hours').url);
    };

    const goBack = () => {
        router.visit(onboarding.businessProfile().url);
    };

    return (
        <OnboardingLayout
            title="Work Hours"
            steps={getStepsWithStatus('hours')}
            currentStepId="hours"
        >
            <div className="space-y-4">
                {/* ── Heading ── */}
                <div className="flex w-full items-start justify-between gap-4">
                    <div>
                        <span className="text-sm font-bold text-leaf dark:text-lime">
                            Step 2 · Work hours
                        </span>
                        <h1 className="mt-1 font-display text-[34px] leading-[0.95] text-forest uppercase sm:text-5xl dark:text-white">
                            Set your hours
                        </h1>
                        <p className="mt-3 max-w-md text-[15px] leading-relaxed text-muted-foreground">
                            Clients can only book you inside these hours. You
                            can change them any time.
                        </p>
                    </div>

                    <div>
                        <button
                            type="button"
                            onClick={skip}
                            className="text-sm whitespace-nowrap text-muted-foreground underline underline-offset-2 transition-colors hover:text-foreground"
                        >
                            Skip for now
                        </button>
                    </div>
                </div>

                {/* ── Validation errors ── */}
                {Object.keys(errors).length > 0 && (
                    <Alert variant="destructive">
                        <AlertCircle className="h-4 w-4" />
                        <AlertTitle>Error</AlertTitle>
                        <AlertDescription>
                            Please fix the errors below before continuing.
                        </AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} className="space-y-3">
                    {/* ── Apply to all shortcut ── */}
                    <div className="flex items-center justify-between gap-3 pt-2">
                        <p className="text-sm font-bold text-ink dark:text-white">
                            Your week
                        </p>

                        <TooltipProvider delayDuration={200}>
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={handleApplyToAll}
                                        className="h-8 shrink-0 gap-1.5 rounded-full border-line px-3.5 text-xs font-semibold"
                                    >
                                        <Copy className="h-3 w-3" />
                                        {applyAllFeedback
                                            ? 'Copied!'
                                            : 'Copy Monday to all days'}
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent
                                    side="left"
                                    className="max-w-[180px] text-center text-xs"
                                >
                                    Copies Monday's start time, end time, and
                                    breaks to every other open day
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </div>

                    {/* ── Day rows ── */}
                    <div className="divide-y divide-line overflow-hidden rounded-[24px] border border-line bg-white dark:divide-white/10 dark:border-white/10 dark:bg-card">
                        {DAYS.map((day) => (
                            <DayScheduleRow
                                key={day}
                                day={day}
                                schedule={data.schedule[day]}
                                onToggle={handleToggleDay}
                                onTimeChange={handleTimeChange}
                                onAddBreak={handleAddBreak}
                                onRemoveBreak={handleRemoveBreak}
                                onBreakChange={handleBreakChange}
                                errors={errors}
                            />
                        ))}
                    </div>

                    {/* ── Footer actions ── */}
                    <div className="flex items-center justify-between gap-4 pt-4">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={goBack}
                            className="text-sm"
                        >
                            Back
                        </Button>

                        <Button
                            type="submit"
                            size="lg"
                            disabled={processing}
                            className="w-full min-w-[120px] sm:w-auto"
                        >
                            {processing && <Spinner className="mr-2" />}
                            Continue
                        </Button>
                    </div>
                </form>
            </div>
        </OnboardingLayout>
    );
}
