import { ContourLines } from '@/components/site/contour-lines';
import { EmptyState } from '@/components/site/empty-state';
import { ProviderCard } from '@/components/site/provider-card';
import { SiteNav } from '@/components/site/site-nav';
import { AppSelect } from '@/components/ui/app-select';
import GuestLayout from '@/layouts/guest-layout';
import { cn } from '@/lib/utils';
// import { findOnMap } from '@/routes';
import explore from '@/routes/explore';
import { type WelcomeProps } from '@/types';
import { Head, InfiniteScroll, router } from '@inertiajs/react';
import { gooeyToast as toast } from 'goey-toast';
import { LocateFixed, Search, Star } from 'lucide-react'; // Map: re-add with the map view button
import { type FormEvent, useState } from 'react';

type Filters = WelcomeProps['filters'] & { location?: string };

const sortOptions = [
    { value: 'recommended', label: 'Recommended' },
    { value: 'rating_desc', label: 'Top rated' },
    { value: 'price_asc', label: 'Price: low to high' },
    { value: 'price_desc', label: 'Price: high to low' },
    { value: 'distance_asc', label: 'Nearest' },
];

const chipClass = (active: boolean) =>
    cn(
        'h-10 shrink-0 rounded-full border px-4 text-sm font-semibold whitespace-nowrap',
        active
            ? 'border-forest bg-forest text-white'
            : 'border-line bg-white text-ink hover:border-sage',
    );

export default function Explore({
    providers,
    categories,
    filters,
    favoriteBusinessIds,
}: Omit<WelcomeProps, 'filters'> & { filters: Filters }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [location, setLocation] = useState(filters.location ?? '');

    const applyFilters = (changes: Partial<Filters>) => {
        const next = { ...filters, ...changes };
        const query = Object.fromEntries(
            Object.entries(next).filter(
                ([, value]) =>
                    value !== null && value !== undefined && value !== '',
            ),
        );

        router.get(explore.index(), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        applyFilters({ search, location });
    };

    const useMyLocation = () => {
        if (!('geolocation' in navigator)) {
            toast.error('Your browser does not support location.');
            return;
        }

        navigator.geolocation.getCurrentPosition(
            ({ coords }) =>
                applyFilters({
                    lat: coords.latitude,
                    lng: coords.longitude,
                    sort: 'distance_asc',
                }),
            () =>
                toast.error(
                    'We could not get your location. Please allow location access and try again.',
                ),
            { timeout: 10000 },
        );
    };

    // const isMapEnabled = Boolean(usePage<SharedData>().props.map_enabled);
    const activeCategory = filters.category ?? '';
    const resultCount = providers?.data?.length ?? 0;

    const filterControls = (
        <>
            <AppSelect
                ariaLabel="Sort by"
                size="sm"
                searchable={false}
                value={filters.sort ?? 'recommended'}
                onChange={(value) => applyFilters({ sort: value })}
                options={sortOptions}
                className="w-44 shrink-0"
                triggerClassName="h-10 rounded-full border-line font-semibold"
            />
            <button
                onClick={() =>
                    applyFilters({
                        min_rating: filters.min_rating ? undefined : 4.5,
                    })
                }
                className={cn(
                    chipClass(Boolean(filters.min_rating)),
                    'flex items-center gap-1.5',
                )}
            >
                <Star
                    className={cn(
                        'size-3.5',
                        filters.min_rating
                            ? 'fill-lime text-lime'
                            : 'fill-forest text-forest',
                    )}
                />{' '}
                4.5+
            </button>
        </>
    );

    return (
        <GuestLayout nav="none">
            <Head title="Explore pros near you" />

            <section className="relative overflow-hidden bg-forest">
                <ContourLines />
                <SiteNav variant="dark" />
                <div className="relative mx-auto flex max-w-[1240px] flex-col gap-6 px-4 pt-6 pb-8 sm:gap-8 sm:px-6 sm:pt-12 sm:pb-14">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <h1 className="font-display text-[44px] leading-[0.9] text-white uppercase sm:text-7xl">
                            Find your <span className="text-lime">pro.</span>
                        </h1>
                        <p className="hidden max-w-90 text-[17px] leading-relaxed text-[#C9E2D3] sm:block">
                            Real prices, real reviews and open slots from pros
                            near you.
                        </p>
                    </div>

                    <form
                        onSubmit={submitSearch}
                        className="rounded-[22px] bg-white p-1.5 sm:flex sm:items-center sm:gap-1 sm:p-2"
                    >
                        <div className="flex items-center gap-1 sm:flex-[1.4_1_0]">
                            <label className="flex flex-1 cursor-text flex-col gap-0.5 rounded-2xl px-4 py-2.5 transition focus-within:bg-mint">
                                <span className="text-xs font-bold">What</span>
                                <input
                                    autoFocus
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Braids, nails, AC repair…"
                                    className="bg-transparent text-base font-semibold caret-forest outline-none placeholder:font-normal placeholder:text-moss"
                                />
                            </label>
                            <button
                                type="submit"
                                aria-label="Search"
                                className="grid size-13 shrink-0 place-items-center rounded-2xl bg-lime text-forest sm:hidden"
                            >
                                <Search className="size-5" />
                            </button>
                        </div>
                        <span className="mx-4 block h-px bg-line sm:mx-0 sm:my-2 sm:h-10 sm:w-px" />
                        <div className="flex items-center gap-1 sm:flex-[1_1_0]">
                            <label className="flex flex-1 cursor-text flex-col gap-0.5 rounded-2xl px-4 py-2.5 transition focus-within:bg-mint">
                                <span className="text-xs font-bold">Where</span>
                                <input
                                    value={location}
                                    onChange={(event) =>
                                        setLocation(event.target.value)
                                    }
                                    placeholder="Area or city"
                                    className="bg-transparent text-base caret-forest outline-none placeholder:text-moss"
                                />
                            </label>
                            <button
                                type="button"
                                onClick={useMyLocation}
                                className={cn(
                                    'flex h-10 shrink-0 items-center gap-1.5 rounded-full px-3.5 text-sm font-semibold transition',
                                    filters.lat
                                        ? 'bg-mint text-forest'
                                        : 'text-moss hover:bg-paper',
                                )}
                            >
                                <LocateFixed className="size-4" /> Near me
                            </button>
                        </div>
                        <button
                            type="submit"
                            className="hidden h-15 shrink-0 items-center justify-center gap-2.5 rounded-2xl bg-lime px-7.5 font-bold text-forest transition hover:brightness-105 sm:flex"
                        >
                            <Search className="size-4.5" /> Search
                        </button>
                    </form>
                </div>
            </section>

            <div className="sticky top-0 z-30 border-b border-line bg-white/90 backdrop-blur-md">
                <div className="mx-auto flex max-w-[1240px] items-center gap-3 px-4 py-3 sm:px-6">
                    <div
                        role="tablist"
                        aria-label="Categories"
                        className="flex min-w-0 flex-1 gap-2 overflow-x-auto [scrollbar-width:none]"
                    >
                        <div className="flex shrink-0 items-center gap-2 lg:hidden">
                            {filterControls}
                            <span className="mx-1 h-6 w-px bg-line" />
                        </div>
                        <button
                            role="tab"
                            aria-selected={!activeCategory}
                            onClick={() =>
                                applyFilters({ category: undefined })
                            }
                            className={chipClass(!activeCategory)}
                        >
                            All
                        </button>
                        {categories.map((category) => (
                            <button
                                key={category.slug}
                                role="tab"
                                aria-selected={activeCategory === category.name}
                                onClick={() =>
                                    applyFilters({ category: category.name })
                                }
                                className={chipClass(
                                    activeCategory === category.name,
                                )}
                            >
                                {category.name}
                            </button>
                        ))}
                    </div>
                    <div className="hidden shrink-0 items-center gap-2 border-l border-line pl-3 lg:flex">
                        {filterControls}
                    </div>
                </div>
            </div>

            <div className="mx-auto flex max-w-[1240px] flex-col gap-7 px-4 pt-8 pb-28 sm:px-6 sm:pt-10">
                <div className="flex flex-col gap-2">
                    <h2 className="font-display text-[32px] leading-[0.95] text-forest uppercase sm:text-5xl">
                        {resultCount === 0
                            ? 'Nothing here yet'
                            : activeCategory
                              ? `${activeCategory} pros`
                              : filters.lat
                                ? 'Pros near you'
                                : 'Top picks for you'}
                    </h2>
                    <p className="text-[15px] text-moss">
                        {filters.search
                            ? `Results for “${filters.search}”`
                            : 'Every pro here has prices and availability listed.'}
                    </p>
                </div>

                {resultCount === 0 ? (
                    <EmptyState
                        illustration="search"
                        title="No pros match that yet"
                        description="Try another area or category, or clear your filters to see everyone near you."
                        actions={
                            <>
                                <button
                                    onClick={() => router.get(explore.index())}
                                    className="h-12 rounded-full bg-forest px-5.5 text-[15px] font-bold text-white"
                                >
                                    Clear filters
                                </button>
                                <button
                                    onClick={useMyLocation}
                                    className="h-12 rounded-full border border-line px-5 text-[15px] font-semibold"
                                >
                                    Use my location
                                </button>
                            </>
                        }
                    />
                ) : (
                    <InfiniteScroll
                        data="providers"
                        buffer={300}
                        next={({ loading }) =>
                            loading && (
                                <div className="mt-8 text-center text-sm text-moss">
                                    Loading more pros…
                                </div>
                            )
                        }
                    >
                        <div className="grid gap-x-6 gap-y-7 sm:grid-cols-2 lg:grid-cols-3">
                            {providers.data.map((provider) => (
                                <ProviderCard
                                    key={provider.id}
                                    provider={provider}
                                    isFavourite={favoriteBusinessIds.includes(
                                        provider.businessId,
                                    )}
                                />
                            ))}
                        </div>
                    </InfiniteScroll>
                )}
            </div>

            {/* Map view button: hidden for now. To bring it back, uncomment this block and the map imports above.
            {isMapEnabled && (
                <Link
                    href={findOnMap()}
                    className="fixed right-4 bottom-5 z-40 flex h-12 items-center gap-2 rounded-full bg-ink px-5.5 text-sm font-bold text-white shadow-[0_12px_30px_-8px_rgba(0,0,0,0.45)] transition hover:bg-forest sm:right-6"
                >
                    <Map className="size-4 text-lime" /> Map view
                </Link>
            )}
            */}
        </GuestLayout>
    );
}
