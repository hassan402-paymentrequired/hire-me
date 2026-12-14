import KeenIcon from '@/components/keen-icon';
import { Pagination } from '@/components/pagination';
import { EmptyState, EmptyStateInset } from '@/components/site/empty-state';
import { CustomAlertDialog } from '@/components/ui/custom-alert-dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import business from '@/routes/business';
import { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import ServiceFormPanel, {
    formatDuration,
    type ServiceFormData,
} from './components/service-form-panel';

interface Service {
    id: string;
    name: string;
    description: string;
    price: number;
    price_is_starting: boolean;
    duration_minutes: number;
    category_id: string | null;
    category_name: string | null;
    service_category_id: string | null;
    service_category_name: string | null;
    status: 'active' | 'inactive';
    bookings_this_month: number;
}

interface ServiceCategory {
    id: string;
    name: string;
    slug: string;
    services_count: number;
}

interface BusinessCategory {
    id: string;
    name: string;
    slug: string;
}

interface Props {
    services: {
        data: Service[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
    };
    businessCategory: BusinessCategory | null;
    serviceCategories: ServiceCategory[];
    filters: {
        search?: string;
        category?: string;
    };
    stats: {
        totalServices: number;
        activeServices: number;
        inactiveServices: number;
        mostBooked: {
            name: string;
            bookings: number;
        } | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: business.dashboard().url,
    },
    {
        title: 'Services',
        href: business.services().url,
    },
];

const servicesUrl = business.services().url;

export default function ServicesIndex({
    services,
    businessCategory,
    serviceCategories,
    filters,
    stats,
}: Props) {
    const [searchQuery, setSearchQuery] = useState(filters.search || '');
    const [isAddModalOpen, setIsAddModalOpen] = useState(false);
    const [editingService, setEditingService] = useState<Service | null>(null);
    const [editingCategory, setEditingCategory] =
        useState<ServiceCategory | null>(null);

    const { data, setData, post, put, processing, reset, errors } =
        useForm<ServiceFormData>({
            service_category_id: serviceCategories[0]?.id || '',
            name: '',
            description: '',
            price: '',
            price_is_starting: false,
            duration_minutes: '60',
            status: 'active',
        });
    const {
        data: categoryData,
        setData: setCategoryData,
        post: postCategory,
        put: putCategory,
        processing: categoryProcessing,
        reset: resetCategory,
        errors: categoryErrors,
        clearErrors: clearCategoryErrors,
    } = useForm({
        name: '',
    });

    useEffect(() => {
        const timeout = window.setTimeout(() => {
            if (searchQuery === (filters.search || '')) {
                return;
            }

            router.get(
                servicesUrl,
                {
                    search: searchQuery || undefined,
                    category: filters.category || undefined,
                },
                { preserveState: true, replace: true, preserveScroll: true },
            );
        }, 350);

        return () => window.clearTimeout(timeout);
    }, [searchQuery, filters.search, filters.category]);

    const filterByCategory = (categoryId: string) => {
        router.get(
            servicesUrl,
            {
                search: searchQuery || undefined,
                category: categoryId === 'all' ? undefined : categoryId,
            },
            { preserveState: true, replace: true, preserveScroll: true },
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (editingService) {
            put(business.services.update(editingService.id).url, {
                preserveScroll: true,
                onSuccess: () => {
                    setEditingService(null);
                    reset();
                },
            });
        } else {
            post(business.services.store().url, {
                preserveScroll: true,
                onSuccess: () => {
                    setIsAddModalOpen(false);
                    reset();
                },
            });
        }
    };

    const handleEdit = (service: Service) => {
        setEditingService(service);
        setData({
            service_category_id: service.service_category_id || '',
            name: service.name,
            description: service.description || '',
            price: String(Number(service.price)),
            price_is_starting: service.price_is_starting,
            duration_minutes: service.duration_minutes.toString(),
            status: service.status,
        });
    };

    const requestDeleteService = (id: string, name: string) => {
        setDeleteTarget({ kind: 'service', id, name });
    };

    const confirmDelete = () => {
        if (!deleteTarget) {
            return;
        }

        if (deleteTarget.kind === 'service') {
            router.delete(business.services.destroy(deleteTarget.id).url, {
                preserveScroll: true,
            });
        } else {
            const deletedId = deleteTarget.id;

            router.delete(business.services.categories.destroy(deletedId).url, {
                preserveScroll: true,
                onSuccess: () => {
                    if (filters.category === deletedId) {
                        filterByCategory('all');
                    }
                },
            });
        }

        setDeleteTarget(null);
    };

    const [togglingId, setTogglingId] = useState<string | null>(null);

    const toggleStatus = (id: string) => {
        if (togglingId) {
            return;
        }

        router.post(
            business.services.toggle(id).url,
            {},
            {
                preserveScroll: true,
                onStart: () => setTogglingId(id),
                onFinish: () => setTogglingId(null),
            },
        );
    };

    const closeCategoryInput = () => {
        setEditingCategory(null);
        setIsAddingCategory(false);
        resetCategory();
        clearCategoryErrors();
    };

    const handleCategorySubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!categoryData.name.trim()) {
            closeCategoryInput();

            return;
        }

        if (editingCategory) {
            putCategory(
                business.services.categories.update(editingCategory.id).url,
                { preserveScroll: true, onSuccess: closeCategoryInput },
            );

            return;
        }

        postCategory(business.services.categories.store().url, {
            preserveScroll: true,
            onSuccess: closeCategoryInput,
        });
    };

    const startAddingCategory = () => {
        setEditingCategory(null);
        resetCategory();
        clearCategoryErrors();
        setIsAddingCategory(true);
    };

    const handleEditCategory = (category: ServiceCategory) => {
        setIsAddingCategory(false);
        clearCategoryErrors();
        setEditingCategory(category);
        setCategoryData('name', category.name);
    };

    const requestDeleteCategory = (category: ServiceCategory) => {
        setDeleteTarget({
            kind: 'category',
            id: category.id,
            name: category.name,
        });
    };

    const categoryFilter = filters.category || 'all';
    const formPanelRef = useRef<HTMLDivElement>(null);
    const [isAddingCategory, setIsAddingCategory] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<
        | { kind: 'service'; id: string; name: string }
        | { kind: 'category'; id: string; name: string }
        | null
    >(null);
    const isServiceFormOpen = isAddModalOpen || !!editingService;

    const visibleServices = services.data;
    const isFiltered = categoryFilter !== 'all' || Boolean(filters.search);

    useEffect(() => {
        if (isServiceFormOpen && window.innerWidth < 1024) {
            formPanelRef.current?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            });
        }
    }, [isServiceFormOpen, editingService?.id]);

    const closeServiceForm = () => {
        setIsAddModalOpen(false);
        setEditingService(null);
        reset();
    };

    const openNewServiceForm = () => {
        setEditingService(null);
        reset();

        if (categoryFilter !== 'all') {
            setData('service_category_id', categoryFilter);
        }

        setIsAddModalOpen(true);
    };

    const filteredCategoryName = serviceCategories.find(
        (category) => category.id === categoryFilter,
    )?.name;
    const isEmptyCategory = Boolean(filteredCategoryName) && !filters.search;

    const card =
        'rounded-[20px] border border-forest/10 bg-card shadow-[0_1px_2px_rgba(19,32,27,0.04)] dark:border-white/10';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Services" />

            <div className="flex w-full flex-col gap-[22px] p-4 md:p-6">
                {/* Header */}
                <header className="flex flex-wrap items-end gap-3">
                    <div className="flex flex-[1_1_300px] flex-col gap-1">
                        <span className="text-[13px] text-muted-foreground">
                            Business
                            {businessCategory
                                ? ` · ${businessCategory.name}`
                                : ''}
                        </span>
                        <h1 className="font-[Sora] text-[28px] font-bold tracking-[-0.02em] text-foreground">
                            Services
                        </h1>
                        <span className="text-sm text-muted-foreground">
                            What clients can book, how long it takes and what it
                            costs.
                        </span>
                    </div>
                    <button
                        type="button"
                        onClick={openNewServiceForm}
                        disabled={serviceCategories.length === 0}
                        className="flex h-11 items-center gap-2 rounded-xl bg-forest px-[18px] text-sm font-semibold text-white hover:bg-forest/90 disabled:opacity-60 dark:bg-lime dark:text-forest"
                    >
                        <KeenIcon name="plus" className="text-lg" />
                        Add service
                    </button>
                </header>

                {/* Summary */}
                <div className="flex flex-wrap items-center gap-2 text-[13px]">
                    <span className="rounded-full bg-mint px-3 py-1.5 font-bold text-forest dark:bg-forest dark:text-lime">
                        {stats.totalServices}{' '}
                        {stats.totalServices === 1 ? 'service' : 'services'}
                    </span>
                    <span className="rounded-full bg-muted px-3 py-1.5 font-semibold text-foreground">
                        {stats.activeServices} bookable
                    </span>
                    {stats.inactiveServices > 0 && (
                        <span className="rounded-full bg-muted px-3 py-1.5 font-semibold text-muted-foreground">
                            {stats.inactiveServices} hidden
                        </span>
                    )}
                    {stats.mostBooked && (
                        <span className="flex items-center gap-1.5 rounded-full bg-lime/40 px-3 py-1.5 font-semibold text-forest dark:bg-lime/15 dark:text-lime">
                            <KeenIcon name="medal-star" className="text-sm" />
                            Most booked: {stats.mostBooked.name} ·{' '}
                            {stats.mostBooked.bookings} this month
                        </span>
                    )}
                </div>

                {/* Filters */}
                <div className="flex flex-wrap items-center gap-2.5">
                    <div className="-mx-4 flex min-w-0 flex-[1_1_100%] gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-auto sm:flex-wrap sm:overflow-visible sm:px-0 sm:pb-0">
                        {[
                            {
                                id: 'all',
                                name: 'All',
                                services_count: stats.totalServices,
                            },
                            ...serviceCategories,
                        ].map((category) => {
                            const isActive = categoryFilter === category.id;
                            const managedCategory = serviceCategories.find(
                                (item) => item.id === category.id,
                            );

                            if (editingCategory?.id === category.id) {
                                return (
                                    <CategoryNameInput
                                        key={category.id}
                                        label={`Rename ${category.name}`}
                                        value={categoryData.name}
                                        onChange={(value) =>
                                            setCategoryData('name', value)
                                        }
                                        onSubmit={handleCategorySubmit}
                                        onCancel={closeCategoryInput}
                                        processing={categoryProcessing}
                                        submitLabel="Save"
                                    />
                                );
                            }

                            return (
                                <div
                                    key={category.id}
                                    className={cn(
                                        'flex h-[38px] shrink-0 items-center rounded-full text-[13px] font-bold',
                                        isActive
                                            ? 'bg-forest text-white dark:bg-lime dark:text-forest'
                                            : 'border border-forest/12 bg-card text-foreground hover:bg-muted dark:border-white/15',
                                    )}
                                >
                                    <button
                                        type="button"
                                        onClick={() =>
                                            filterByCategory(category.id)
                                        }
                                        aria-pressed={isActive}
                                        className={cn(
                                            'flex h-full items-center gap-2 rounded-full pl-3.5',
                                            isActive && managedCategory
                                                ? 'pr-1.5'
                                                : 'pr-3.5',
                                        )}
                                    >
                                        {category.name}
                                        <span
                                            className={
                                                isActive
                                                    ? 'rounded-full bg-lime px-[7px] py-px text-[11px] text-forest dark:bg-forest dark:text-lime'
                                                    : 'rounded-full bg-muted px-[7px] py-px text-[11px] text-muted-foreground'
                                            }
                                        >
                                            {category.services_count}
                                        </span>
                                    </button>
                                    {isActive && managedCategory && (
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <button
                                                    type="button"
                                                    aria-label={`Manage ${category.name}`}
                                                    className="mr-1 flex size-7 items-center justify-center rounded-full hover:bg-white/15 dark:hover:bg-forest/15"
                                                >
                                                    <KeenIcon
                                                        name="dots-horizontal"
                                                        className="text-base"
                                                    />
                                                </button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="start"
                                                className="min-w-[11rem] rounded-xl border border-forest/12 p-1 shadow-lg dark:border-white/15"
                                            >
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        handleEditCategory(
                                                            managedCategory,
                                                        )
                                                    }
                                                >
                                                    <KeenIcon
                                                        name="pencil"
                                                        className="mr-2 text-sm"
                                                    />
                                                    Rename
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    disabled={
                                                        managedCategory.services_count >
                                                        0
                                                    }
                                                    onClick={() =>
                                                        requestDeleteCategory(
                                                            managedCategory,
                                                        )
                                                    }
                                                    className="font-semibold text-destructive focus:text-destructive"
                                                >
                                                    <KeenIcon
                                                        name="trash"
                                                        className="mr-2 text-sm"
                                                    />
                                                    <span className="flex flex-col">
                                                        Delete
                                                        {managedCategory.services_count >
                                                            0 && (
                                                            <span className="text-[11px] font-normal text-muted-foreground">
                                                                Move its
                                                                services first
                                                            </span>
                                                        )}
                                                    </span>
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    )}
                                </div>
                            );
                        })}
                        {isAddingCategory && serviceCategories.length > 0 ? (
                            <CategoryNameInput
                                label="New category name"
                                value={categoryData.name}
                                onChange={(value) =>
                                    setCategoryData('name', value)
                                }
                                onSubmit={handleCategorySubmit}
                                onCancel={closeCategoryInput}
                                processing={categoryProcessing}
                                submitLabel="Add"
                            />
                        ) : (
                            serviceCategories.length > 0 && (
                                <button
                                    type="button"
                                    onClick={startAddingCategory}
                                    className="flex h-[38px] shrink-0 items-center gap-1.5 rounded-full border border-dashed border-forest/25 px-3 text-[13px] font-bold text-forest hover:bg-mint dark:border-white/20 dark:text-lime dark:hover:bg-forest"
                                >
                                    <KeenIcon
                                        name="plus"
                                        className="text-[13px]"
                                    />
                                    Category
                                </button>
                            )
                        )}
                    </div>
                    <label className="flex h-10 w-full items-center gap-2.5 rounded-[10px] border border-forest/12 bg-card px-3 text-muted-foreground sm:w-auto sm:flex-[0_1_240px] dark:border-white/15">
                        <KeenIcon name="magnifier" className="text-base" />
                        <input
                            type="search"
                            aria-label="Search services"
                            placeholder="Search services…"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            className="w-full border-0 bg-transparent text-sm text-foreground outline-none placeholder:text-muted-foreground"
                        />
                    </label>
                </div>

                {categoryErrors.name && serviceCategories.length > 0 && (
                    <p className="-mt-3 text-xs font-bold text-destructive">
                        {categoryErrors.name}
                    </p>
                )}

                {serviceCategories.length === 0 && (
                    <form
                        onSubmit={handleCategorySubmit}
                        className="flex flex-col gap-3 rounded-2xl bg-lime p-4 text-forest"
                    >
                        <div className="flex items-start gap-3">
                            <KeenIcon
                                name="information-2"
                                className="mt-0.5 text-xl"
                            />
                            <div className="flex flex-col gap-0.5">
                                <span className="text-sm font-bold">
                                    Start with a category
                                </span>
                                <span className="text-[13px]">
                                    Group your services, e.g. Braids, Nails or
                                    Haircuts. You can add more later.
                                </span>
                            </div>
                        </div>
                        <div className="flex gap-2">
                            <input
                                aria-label="Category name"
                                value={categoryData.name}
                                onChange={(e) =>
                                    setCategoryData('name', e.target.value)
                                }
                                placeholder="e.g. Braids"
                                className="h-11 min-w-0 flex-1 rounded-xl border border-forest/20 bg-white px-3.5 text-sm text-ink outline-none placeholder:text-moss/70 focus-visible:ring-[3px] focus-visible:ring-forest/20"
                            />
                            <button
                                type="submit"
                                disabled={
                                    categoryProcessing ||
                                    !categoryData.name.trim()
                                }
                                className="flex h-11 shrink-0 items-center gap-2 rounded-xl bg-forest px-4 text-sm font-bold text-white disabled:opacity-60"
                            >
                                {categoryProcessing && <Spinner />}
                                Create
                            </button>
                        </div>
                        {categoryErrors.name && (
                            <p className="text-xs font-bold text-red-700">
                                {categoryErrors.name}
                            </p>
                        )}
                    </form>
                )}

                <div className="flex flex-col gap-4 lg:flex-row lg:items-start">
                    {isServiceFormOpen && (
                        <div
                            ref={formPanelRef}
                            className="order-first scroll-mt-4 lg:order-last"
                        >
                            <ServiceFormPanel
                                key={editingService?.id ?? 'new'}
                                isEditing={!!editingService}
                                data={data}
                                setData={setData}
                                errors={errors}
                                processing={processing}
                                categories={serviceCategories}
                                onSubmit={handleSubmit}
                                onClose={closeServiceForm}
                            />
                        </div>
                    )}
                    <div className="flex min-w-0 flex-1 flex-col gap-4">
                        {services.data.length === 0 &&
                            !isFiltered &&
                            serviceCategories.length > 0 && (
                                <EmptyState
                                    illustration="reviews"
                                    title="No services yet"
                                    description="Add what clients can book — name, price, duration and category."
                                    contextLabel="Services"
                                    className="bg-card"
                                    actions={
                                        <button
                                            type="button"
                                            onClick={openNewServiceForm}
                                            className="flex h-12 items-center rounded-full bg-forest px-6 text-[15px] font-bold text-white dark:bg-lime dark:text-forest"
                                        >
                                            Add a service
                                        </button>
                                    }
                                />
                            )}

                        {services.data.length === 0 && isFiltered && (
                            <EmptyStateInset
                                borderTop
                                illustration={
                                    isEmptyCategory ? 'bookings' : 'search'
                                }
                                title={
                                    isEmptyCategory
                                        ? `Nothing in ${filteredCategoryName} yet`
                                        : 'No services match'
                                }
                                description={
                                    isEmptyCategory
                                        ? 'Add a service and it will be filed here.'
                                        : 'Try another category or clear your search.'
                                }
                                className="rounded-[20px] border border-forest/10 bg-card dark:border-white/10"
                                action={
                                    isEmptyCategory ? (
                                        <button
                                            type="button"
                                            onClick={openNewServiceForm}
                                            className="mt-2 flex h-10 items-center gap-2 rounded-xl bg-forest px-4 text-sm font-bold text-white dark:bg-lime dark:text-forest"
                                        >
                                            <KeenIcon
                                                name="plus"
                                                className="text-base"
                                            />
                                            Add a service
                                        </button>
                                    ) : undefined
                                }
                            />
                        )}

                        {visibleServices.length > 0 && (
                            <div className="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-4">
                                {visibleServices.map((service) => {
                                    const isActive =
                                        service.status === 'active';

                                    return (
                                        <article
                                            key={service.id}
                                            className={cn(
                                                card,
                                                'relative flex flex-col gap-3 p-[18px] transition-shadow hover:shadow-md',
                                                !isActive && 'opacity-60',
                                                editingService?.id ===
                                                    service.id &&
                                                    'ring-2 ring-lime',
                                            )}
                                        >
                                            <div className="relative z-10 flex items-center justify-between gap-2">
                                                <span className="truncate rounded-full bg-mint px-2.5 py-1 text-[11px] font-bold text-forest dark:bg-forest dark:text-lime">
                                                    {service.service_category_name ||
                                                        service.category_name ||
                                                        'Uncategorised'}
                                                </span>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <button
                                                            type="button"
                                                            aria-label={`More for ${service.name}`}
                                                            className="flex size-9 shrink-0 items-center justify-center rounded-[10px] border border-forest/20 bg-paper text-forest shadow-sm transition-colors hover:border-forest/35 hover:bg-mint dark:border-white/20 dark:bg-forest/40 dark:text-lime dark:hover:bg-forest"
                                                        >
                                                            <KeenIcon
                                                                name="dots-horizontal"
                                                                className="text-[18px]"
                                                            />
                                                        </button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent
                                                        align="end"
                                                        className="min-w-[9.5rem] rounded-xl border border-forest/12 p-1 shadow-lg dark:border-white/15"
                                                    >
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                handleEdit(
                                                                    service,
                                                                )
                                                            }
                                                        >
                                                            <KeenIcon
                                                                name="pencil"
                                                                className="mr-2 text-sm"
                                                            />
                                                            Edit
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                requestDeleteService(
                                                                    service.id,
                                                                    service.name,
                                                                )
                                                            }
                                                            className="font-semibold text-destructive focus:text-destructive"
                                                        >
                                                            <KeenIcon
                                                                name="trash"
                                                                className="mr-2 text-sm"
                                                            />
                                                            Delete
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </div>
                                            <div className="flex flex-col gap-1">
                                                <h3 className="font-[Sora] text-[17px] font-semibold text-foreground">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            handleEdit(service)
                                                        }
                                                        className="text-left after:absolute after:inset-0 after:rounded-[20px] focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-lime"
                                                    >
                                                        {service.name}
                                                    </button>
                                                </h3>
                                                <p className="line-clamp-2 text-[13px] leading-normal text-muted-foreground">
                                                    {service.description ||
                                                        'No description yet.'}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-1.5">
                                                <span className="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-bold text-foreground">
                                                    <KeenIcon
                                                        name="time"
                                                        className="text-[13px]"
                                                    />
                                                    {formatDuration(
                                                        Number(
                                                            service.duration_minutes,
                                                        ),
                                                    )}
                                                </span>
                                                <span className="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-bold text-foreground">
                                                    <KeenIcon
                                                        name="calendar-tick"
                                                        className="text-[13px]"
                                                    />
                                                    {
                                                        service.bookings_this_month
                                                    }{' '}
                                                    this month
                                                </span>
                                            </div>
                                            <div className="mt-auto h-px bg-forest/[0.08] dark:bg-white/10" />
                                            <div className="flex items-center justify-between gap-2.5">
                                                <span className="font-[Sora] text-xl font-bold text-forest dark:text-lime">
                                                    {service.price_is_starting && (
                                                        <span className="mr-1 text-sm font-semibold text-muted-foreground">
                                                            from
                                                        </span>
                                                    )}
                                                    ₦
                                                    {Number(
                                                        service.price,
                                                    ).toLocaleString()}
                                                </span>
                                                <div className="relative z-10 flex items-center gap-2">
                                                    <span
                                                        className={
                                                            isActive
                                                                ? 'text-xs font-bold text-leaf dark:text-lime'
                                                                : 'text-xs font-bold text-muted-foreground'
                                                        }
                                                    >
                                                        {isActive
                                                            ? 'Active'
                                                            : 'Hidden'}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        role="switch"
                                                        aria-checked={isActive}
                                                        aria-label={`${service.name} available for booking`}
                                                        onClick={() =>
                                                            toggleStatus(
                                                                service.id,
                                                            )
                                                        }
                                                        disabled={
                                                            togglingId ===
                                                            service.id
                                                        }
                                                        className={`flex h-[26px] w-11 shrink-0 items-center rounded-full p-[3px] transition-colors disabled:opacity-60 ${
                                                            isActive
                                                                ? 'justify-end bg-forest'
                                                                : 'justify-start bg-sage/50 dark:bg-white/15'
                                                        }`}
                                                    >
                                                        <span
                                                            className={`size-5 rounded-full ${isActive ? 'bg-lime' : 'bg-white'}`}
                                                        />
                                                    </button>
                                                </div>
                                            </div>
                                        </article>
                                    );
                                })}

                                {serviceCategories.length > 0 &&
                                    visibleServices.length > 0 && (
                                        <button
                                            type="button"
                                            onClick={openNewServiceForm}
                                            className="flex min-h-[240px] flex-col items-center justify-center gap-2.5 rounded-[20px] border-[1.5px] border-dashed border-forest/25 text-forest hover:bg-mint/50 dark:border-white/20 dark:text-lime dark:hover:bg-white/[0.03]"
                                        >
                                            <span className="flex size-12 items-center justify-center rounded-[14px] bg-lime text-forest">
                                                <KeenIcon
                                                    name="plus"
                                                    className="text-[22px]"
                                                />
                                            </span>
                                            <span className="font-[Sora] text-[15px] font-semibold">
                                                Add a service
                                            </span>
                                            <span className="text-[13px] text-muted-foreground">
                                                Price, duration and category
                                            </span>
                                        </button>
                                    )}
                            </div>
                        )}
                    </div>
                </div>

                {services.links?.length > 3 && (
                    <div className="flex justify-center">
                        <Pagination links={services.links} />
                    </div>
                )}
            </div>

            <CustomAlertDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleteTarget(null);
                    }
                }}
                icon={
                    <span className="flex size-14 items-center justify-center rounded-2xl bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300">
                        <KeenIcon name="trash" className="text-3xl" />
                    </span>
                }
                title={
                    deleteTarget?.kind === 'category'
                        ? `Delete “${deleteTarget.name}”?`
                        : 'Delete this service?'
                }
                description={
                    deleteTarget?.kind === 'category'
                        ? 'This category is empty, so nothing else changes. This cannot be undone.'
                        : deleteTarget
                          ? `“${deleteTarget.name}” will be removed from your menu and clients won't be able to book it. Past bookings keep their details.`
                          : ''
                }
                acceptLabel="Delete"
                rejectLabel="Cancel"
                onAccept={confirmDelete}
                acceptVariant="destructive"
                rejectVariant="outline"
            />
        </AppLayout>
    );
}

function CategoryNameInput({
    label,
    value,
    onChange,
    onSubmit,
    onCancel,
    processing,
    submitLabel,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    onSubmit: (e: React.FormEvent) => void;
    onCancel: () => void;
    processing: boolean;
    submitLabel: string;
}) {
    return (
        <form
            onSubmit={onSubmit}
            className="flex h-[38px] shrink-0 items-center gap-1 rounded-full border border-forest bg-card pr-1 pl-3.5 ring-[3px] ring-lime/50 dark:border-lime"
        >
            <input
                autoFocus
                aria-label={label}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                onKeyDown={(e) => {
                    if (e.key === 'Escape') {
                        onCancel();
                    }
                }}
                placeholder="Category name"
                maxLength={120}
                className="w-32 bg-transparent text-[13px] font-bold text-foreground outline-none placeholder:font-normal placeholder:text-muted-foreground"
            />
            <button
                type="submit"
                disabled={processing}
                className="flex h-7 items-center gap-1.5 rounded-full bg-forest px-3 text-xs font-bold text-white disabled:opacity-60 dark:bg-lime dark:text-forest"
            >
                {processing && <Spinner />}
                {submitLabel}
            </button>
            <button
                type="button"
                onClick={onCancel}
                aria-label="Cancel"
                className="flex size-7 items-center justify-center rounded-full text-muted-foreground hover:bg-muted"
            >
                <KeenIcon name="cross" className="text-xs" />
            </button>
        </form>
    );
}
