import { Pagination } from '@/components/pagination';
import { AppSelect } from '@/components/ui/app-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { AlertCircle, Calendar, CheckCircle2 } from 'lucide-react';
import { useState } from 'react';

interface Report {
    id: number;
    reason: string;
    description: string;
    user_name: string;
    user_email: string;
    appointment_id: number | null;
    provider_name: string;
    reported_by: 'client' | 'provider';
    held_amount: number;
    resolved_at: string | null;
    resolved_by: number | null;
    created_at: string;
}

interface Props {
    reports: {
        data: Report[];
        links: any[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: {
        status?: string;
        reason?: string;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Moderation',
        href: '',
    },
    {
        title: 'Reports',
        href: '',
    },
];

export default function ModerationReports({ reports, filters }: Props) {
    const [resolvingReport, setResolvingReport] = useState<Report | null>(null);
    const [actionTaken, setActionTaken] = useState('');
    const [penaltyApplied, setPenaltyApplied] = useState('none');
    const [paymentAction, setPaymentAction] = useState('none');
    const [isResolving, setIsResolving] = useState(false);

    const { data, setData, get } = useForm({
        status: filters.status || '',
        reason: filters.reason || '',
    });

    const handleFilter = () => {
        get('/admin/moderation/reports', {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const closeResolve = () => {
        setResolvingReport(null);
        setActionTaken('');
        setPenaltyApplied('none');
        setPaymentAction('none');
    };

    const reportedParty =
        resolvingReport?.reported_by === 'client'
            ? resolvingReport.provider_name
            : 'the client';

    const handleResolve = () => {
        if (!resolvingReport) return;

        router.post(
            `/admin/moderation/reports/${resolvingReport.id}/resolve`,
            {
                action_taken: actionTaken,
                penalty_applied:
                    penaltyApplied === 'none' ? null : penaltyApplied,
                payment_action: paymentAction,
            },
            {
                preserveScroll: true,
                onStart: () => setIsResolving(true),
                onSuccess: closeResolve,
                onFinish: () => setIsResolving(false),
            },
        );
    };

    const getReasonBadgeVariant = (reason: string) => {
        switch (reason.toLowerCase()) {
            case 'fraud':
            case 'scam':
                return 'destructive';
            case 'inappropriate':
            case 'harassment':
                return 'default';
            default:
                return 'secondary';
        }
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs}>
            <Head title="Moderation - Reports" />

            <div className="space-y-6 p-6">
                {/* Header */}
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        User Reports
                    </h1>
                    <p className="text-muted-foreground">
                        Review and resolve user reports
                    </p>
                </div>

                {/* Filters */}
                <Card>
                    <CardHeader>
                        <CardTitle>Filters</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="space-y-2">
                                <label className="text-sm font-medium">
                                    Status
                                </label>
                                <AppSelect
                                    value={data.status}
                                    onChange={(value) =>
                                        setData('status', value)
                                    }
                                    placeholder="All statuses"
                                    size="sm"
                                    searchable={false}
                                    options={[
                                        { value: 'all', label: 'All statuses' },
                                        {
                                            value: 'unresolved',
                                            label: 'Unresolved',
                                        },
                                        {
                                            value: 'resolved',
                                            label: 'Resolved',
                                        },
                                    ]}
                                />
                            </div>

                            <div className="space-y-2">
                                <label className="text-sm font-medium">
                                    Reason
                                </label>
                                <AppSelect
                                    value={data.reason}
                                    onChange={(value) =>
                                        setData('reason', value)
                                    }
                                    placeholder="All reasons"
                                    size="sm"
                                    searchable={false}
                                    options={[
                                        { value: 'all', label: 'All reasons' },
                                        { value: 'no-show', label: 'No-show' },
                                        {
                                            value: 'poor-service',
                                            label: 'Poor service',
                                        },
                                        {
                                            value: 'incorrect-price',
                                            label: 'Incorrect price',
                                        },
                                        {
                                            value: 'unprofessional',
                                            label: 'Unprofessional behaviour',
                                        },
                                        {
                                            value: 'safety-concern',
                                            label: 'Safety concern',
                                        },
                                        { value: 'other', label: 'Other' },
                                    ]}
                                />
                            </div>
                        </div>

                        <div className="mt-4">
                            <Button onClick={handleFilter}>
                                Apply Filters
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                {/* Reports Table */}
                <Card>
                    <CardHeader>
                        <CardTitle>
                            Reports ({reports.total.toLocaleString()})
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {reports.data.length === 0 ? (
                            <div className="py-8 text-center text-muted-foreground">
                                No reports found
                            </div>
                        ) : (
                            <>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>User</TableHead>
                                            <TableHead>Reason</TableHead>
                                            <TableHead>Description</TableHead>
                                            <TableHead>Provider</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Date</TableHead>
                                            <TableHead className="text-right">
                                                Actions
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {reports.data.map((report) => (
                                            <TableRow key={report.id}>
                                                <TableCell>
                                                    <div>
                                                        <div className="font-medium">
                                                            {report.user_name}
                                                        </div>
                                                        <div className="text-sm text-muted-foreground">
                                                            {report.user_email}
                                                        </div>
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant={
                                                            getReasonBadgeVariant(
                                                                report.reason,
                                                            ) as any
                                                        }
                                                    >
                                                        {report.reason}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="max-w-xs truncate">
                                                    {report.description}
                                                </TableCell>
                                                <TableCell>
                                                    {report.provider_name}
                                                </TableCell>
                                                <TableCell>
                                                    {report.resolved_at ? (
                                                        <Badge
                                                            variant="outline"
                                                            className="flex w-fit items-center gap-1"
                                                        >
                                                            <CheckCircle2 className="h-3 w-3" />
                                                            Resolved
                                                        </Badge>
                                                    ) : (
                                                        <Badge
                                                            variant="secondary"
                                                            className="flex w-fit items-center gap-1"
                                                        >
                                                            <AlertCircle className="h-3 w-3" />
                                                            Pending
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex items-center gap-1 text-sm text-muted-foreground">
                                                        <Calendar className="h-3 w-3" />
                                                        {new Date(
                                                            report.created_at,
                                                        ).toLocaleDateString()}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {!report.resolved_at && (
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setResolvingReport(
                                                                    report,
                                                                )
                                                            }
                                                        >
                                                            Resolve
                                                        </Button>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>

                                <div className="mt-4">
                                    <Pagination links={reports.links} />
                                </div>
                            </>
                        )}
                    </CardContent>
                </Card>

                {/* Resolve Dialog */}
                <Dialog
                    open={!!resolvingReport}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeResolve();
                        }
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Resolve Report</DialogTitle>
                            <DialogDescription>
                                {resolvingReport?.held_amount
                                    ? `₦${resolvingReport.held_amount.toLocaleString()} is on hold for this booking until you decide.`
                                    : 'No payment is on hold for this booking.'}
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4">
                            <div className="space-y-2">
                                <Label htmlFor="action_taken">
                                    Action Taken *
                                </Label>
                                <Textarea
                                    id="action_taken"
                                    placeholder="Describe the action taken..."
                                    value={actionTaken}
                                    onChange={(e) =>
                                        setActionTaken(e.target.value)
                                    }
                                    rows={4}
                                />
                            </div>

                            {!!resolvingReport?.held_amount && (
                                <div className="space-y-2">
                                    <Label htmlFor="payment_action">
                                        Held payment
                                    </Label>
                                    <AppSelect
                                        id="payment_action"
                                        value={paymentAction}
                                        onChange={setPaymentAction}
                                        size="sm"
                                        searchable={false}
                                        options={[
                                            {
                                                value: 'none',
                                                label: 'Leave it, pay out as normal',
                                            },
                                            {
                                                value: 'refund',
                                                label: 'Refund the client in full',
                                            },
                                            {
                                                value: 'release',
                                                label: 'Pay the provider now',
                                            },
                                        ]}
                                    />
                                </div>
                            )}

                            <div className="space-y-2">
                                <Label htmlFor="penalty_applied">
                                    Penalty for {reportedParty} (optional)
                                </Label>
                                <AppSelect
                                    value={penaltyApplied}
                                    onChange={setPenaltyApplied}
                                    placeholder="Select penalty"
                                    size="sm"
                                    searchable={false}
                                    options={[
                                        { value: 'none', label: 'None' },
                                        { value: 'warning', label: 'Warning' },
                                        {
                                            value: 'suspend',
                                            label: 'Suspend Account',
                                        },
                                        { value: 'ban', label: 'Ban Account' },
                                    ]}
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                variant="outline"
                                onClick={closeResolve}
                            >
                                Cancel
                            </Button>
                            <Button
                                onClick={handleResolve}
                                disabled={!actionTaken || isResolving}
                            >
                                Resolve Report
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AdminLayout>
    );
}
