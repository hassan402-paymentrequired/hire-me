import BrandLogo from '@/components/brand-logo';
import KeenIcon from '@/components/keen-icon';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Poster {
    business_name: string;
    area: string | null;
    booking_url: string;
    short_url: string;
    qr_svg: string;
}

type Design = 'poster' | 'card';

const designs: { value: Design; title: string; hint: string }[] = [
    { value: 'poster', title: 'Wall poster', hint: 'A4 · scales up to A3' },
    { value: 'card', title: 'Counter cards', hint: '2 × A5 on one sheet' },
];

/** Keeps the poster's colours when printed. */
const printExact =
    '[print-color-adjust:exact] [-webkit-print-color-adjust:exact]';

export default function QrPoster({
    poster,
    back,
}: {
    poster: Poster;
    back: { url: string; label: string };
}) {
    const [design, setDesign] = useState<Design>('poster');
    const hasOnlinePayments =
        usePage<SharedData>().props.features?.online_payments ?? true;
    const paymentLine = hasOnlinePayments
        ? 'Pay safely online.'
        : 'Pay at your visit.';

    const downloadQr = () => {
        const url = URL.createObjectURL(
            new Blob([poster.qr_svg], { type: 'image/svg+xml' }),
        );
        const link = document.createElement('a');
        link.href = url;
        link.download = `${poster.business_name.replace(/[^a-z0-9]+/gi, '-').toLowerCase()}-booking-qr.svg`;
        link.click();
        URL.revokeObjectURL(url);
    };

    return (
        <>
            <Head title={`QR poster · ${poster.business_name}`} />
            <style>{`@page { size: A4 ${design === 'card' ? 'landscape' : 'portrait'}; margin: 0; }`}</style>

            <div className="min-h-screen bg-paper print:min-h-0 print:bg-white">
                <header className="sticky top-0 z-10 border-b border-line bg-white/95 backdrop-blur print:hidden">
                    <div className="mx-auto flex max-w-[1100px] flex-wrap items-center gap-3 px-4 py-3 sm:px-6">
                        <Link
                            href={back.url}
                            className="flex h-10 items-center gap-2 rounded-full px-3 text-sm font-semibold text-ink hover:bg-paper"
                        >
                            <KeenIcon name="arrow-left" className="text-base" />
                            {back.label}
                        </Link>
                        <div className="ml-auto flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={downloadQr}
                                className="flex h-10 items-center gap-2 rounded-full border border-line px-4 text-sm font-bold text-ink hover:bg-paper"
                            >
                                <KeenIcon
                                    name="cloud-download"
                                    className="text-base"
                                />
                                QR only
                            </button>
                            <button
                                type="button"
                                onClick={() => window.print()}
                                className="flex h-10 items-center gap-2 rounded-full bg-forest px-5 text-sm font-bold text-white hover:bg-forest-deep"
                            >
                                <KeenIcon
                                    name="printer"
                                    className="text-base"
                                />
                                Print or save PDF
                            </button>
                        </div>
                    </div>
                </header>

                <main className="mx-auto flex max-w-[1100px] flex-col gap-6 px-4 py-6 sm:px-6 print:block print:max-w-none print:p-0">
                    <div className="flex flex-col gap-4 print:hidden">
                        <div className="flex flex-col gap-1">
                            <h1 className="font-display text-3xl text-ink uppercase sm:text-4xl">
                                Your QR poster
                            </h1>
                            <p className="max-w-[560px] text-[15px] leading-relaxed text-moss">
                                Put it up where clients wait or pay. Anyone who
                                scans it lands on your booking page. No need to
                                share your link every time.
                            </p>
                        </div>
                        <div
                            role="radiogroup"
                            aria-label="Poster design"
                            className="flex flex-wrap gap-2"
                        >
                            {designs.map((option) => (
                                <button
                                    key={option.value}
                                    type="button"
                                    role="radio"
                                    aria-checked={design === option.value}
                                    onClick={() => setDesign(option.value)}
                                    className={cn(
                                        'flex flex-col items-start rounded-2xl border px-4 py-2.5 text-left transition-colors',
                                        design === option.value
                                            ? 'border-2 border-forest bg-mint'
                                            : 'border-line bg-white hover:bg-paper',
                                    )}
                                >
                                    <span className="text-sm font-bold text-ink">
                                        {option.title}
                                    </span>
                                    <span className="text-xs text-moss">
                                        {option.hint}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Real-size sheet; shrunk on small screens so the whole page shows. */}
                    <div className="overflow-x-auto pb-2 print:overflow-visible print:p-0">
                        <div className="mx-auto w-max shadow-[0_20px_60px_-20px_rgba(14,59,46,0.35)] max-lg:[zoom:0.7] max-sm:[zoom:0.42] print:shadow-none print:[zoom:1]">
                            {design === 'poster' ? (
                                <WallPoster
                                    poster={poster}
                                    paymentLine={paymentLine}
                                />
                            ) : (
                                <div className="flex h-[210mm] w-[297mm] bg-white">
                                    <CounterCard poster={poster} />
                                    <div
                                        aria-hidden
                                        className="w-0 border-l border-dashed border-moss/50"
                                    />
                                    <CounterCard poster={poster} />
                                </div>
                            )}
                        </div>
                    </div>

                    <p className="text-center text-sm text-moss print:hidden">
                        Tip: print on thick paper, or take the PDF to a print
                        shop for an A3 poster.
                    </p>
                </main>
            </div>
        </>
    );
}

function QrBox({ svg, className }: { svg: string; className?: string }) {
    return (
        <div
            role="img"
            aria-label="QR code to your booking page"
            className={cn('[&>svg]:block [&>svg]:size-full', className)}
            dangerouslySetInnerHTML={{ __html: svg }}
        />
    );
}

function WallPoster({
    poster,
    paymentLine,
}: {
    poster: Poster;
    paymentLine: string;
}) {
    return (
        <article
            className={cn(
                'relative flex h-[297mm] w-[210mm] flex-col overflow-hidden bg-forest px-[16mm] pt-[14mm] pb-[12mm] text-white',
                printExact,
            )}
        >
            <PosterRings />

            <div className="relative flex items-center justify-between">
                <BrandLogo onDark />
                <span className="rounded-full bg-lime px-4 py-1.5 text-sm font-bold text-forest">
                    Book online
                </span>
            </div>

            <h2 className="relative mt-[10mm] font-display text-[25mm] leading-[0.88] tracking-[-0.01em] uppercase">
                Skip the
                <br />
                wait.
                <br />
                <span className="text-lime">Scan to book.</span>
            </h2>

            <div className="relative mt-[8mm] flex items-end gap-[10mm]">
                <div className="flex shrink-0 flex-col items-center gap-[3mm]">
                    <div className="rounded-[7mm] bg-lime p-[3mm]">
                        <div className="rounded-[5mm] bg-white p-[5mm]">
                            <QrBox
                                svg={poster.qr_svg}
                                className="size-[82mm]"
                            />
                        </div>
                    </div>
                    <span className="text-[3.6mm] font-semibold text-sage">
                        {poster.short_url}
                    </span>
                </div>

                <div className="flex min-w-0 flex-col gap-[6mm] pb-[9mm]">
                    {[
                        'Open your phone camera',
                        'Point it at the code',
                        'Pick a time that suits you',
                    ].map((step, index) => (
                        <div
                            key={step}
                            className="flex items-center gap-[3.5mm]"
                        >
                            <span className="grid size-[10mm] shrink-0 place-items-center rounded-full bg-lime font-display text-[4.5mm] text-forest">
                                {index + 1}
                            </span>
                            <span className="text-[4.6mm] leading-tight font-bold">
                                {step}
                            </span>
                        </div>
                    ))}
                </div>
            </div>

            <div className="relative mt-auto flex items-end justify-between gap-[8mm] border-t border-white/15 pt-[6mm]">
                <div className="flex min-w-0 flex-col gap-[1.5mm]">
                    <span className="truncate font-[Sora] text-[8mm] leading-tight font-bold">
                        {poster.business_name}
                    </span>
                    {poster.area && (
                        <span className="text-[4mm] text-sage">
                            {poster.area}
                        </span>
                    )}
                </div>
                <span className="shrink-0 text-right text-[4mm] leading-snug font-semibold text-lime">
                    No calls. No DMs.
                    <br />
                    {paymentLine}
                </span>
            </div>
        </article>
    );
}

function CounterCard({ poster }: { poster: Poster }) {
    return (
        <article
            className={cn(
                'flex h-[210mm] w-[148.5mm] flex-col items-center bg-lime px-[12mm] pt-[12mm] pb-[10mm] text-center text-forest',
                printExact,
            )}
        >
            <span className="text-[4.4mm] font-bold">
                Prefer to book online?
            </span>
            <h2 className="mt-[3mm] font-display text-[13mm] leading-[0.9] uppercase">
                Scan to
                <br />
                book us
            </h2>

            <div className="mt-[8mm] rounded-[6mm] bg-white p-[5mm] shadow-[0_6mm_14mm_-6mm_rgba(14,59,46,0.4)]">
                <QrBox svg={poster.qr_svg} className="size-[72mm]" />
            </div>

            <p className="mt-[6mm] max-w-[100mm] text-[4.2mm] leading-snug font-semibold">
                Open your camera, scan the code and pick a time. Done in under a
                minute.
            </p>

            <div className="mt-auto flex w-full flex-col items-center gap-[2mm] border-t border-forest/20 pt-[5mm]">
                <span className="font-[Sora] text-[6mm] leading-tight font-bold">
                    {poster.business_name}
                </span>
                <BrandLogo className="scale-90" />
            </div>
        </article>
    );
}

function PosterRings() {
    return (
        <svg
            aria-hidden
            viewBox="0 0 400 400"
            fill="none"
            className="pointer-events-none absolute -right-[40mm] -bottom-[30mm] size-[150mm] opacity-15"
        >
            {[60, 100, 140, 180].map((radius) => (
                <circle
                    key={radius}
                    cx="200"
                    cy="200"
                    r={radius}
                    stroke="#C8F169"
                    strokeWidth="2"
                />
            ))}
        </svg>
    );
}
