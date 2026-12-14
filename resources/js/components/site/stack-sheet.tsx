import { cn } from '@/lib/utils';
import { type ReactNode, useEffect, useRef, useState } from 'react';

interface StackSheetProps {
    children: ReactNode;
    className?: string;
    /** Anchor id, so links like /#pricing can jump to the sheet. */
    id?: string;
    /** Rounds the top corners and adds the lifted shadow; off for the first sheet on a page. */
    lifted?: boolean;
}

/**
 * A full-width section that sticks while the next sheet slides up over it.
 * Sheets taller than the screen scroll all the way through first, then stick by their bottom edge.
 */
export function StackSheet({
    children,
    className,
    id,
    lifted = true,
}: StackSheetProps) {
    const sheetRef = useRef<HTMLElement>(null);
    const [stickyTop, setStickyTop] = useState(0);

    useEffect(() => {
        const sheet = sheetRef.current;

        if (!sheet) {
            return;
        }

        const updateStickyTop = () =>
            setStickyTop(Math.min(0, window.innerHeight - sheet.offsetHeight));

        updateStickyTop();

        const resizeObserver = new ResizeObserver(updateStickyTop);
        resizeObserver.observe(sheet);
        window.addEventListener('resize', updateStickyTop);

        return () => {
            resizeObserver.disconnect();
            window.removeEventListener('resize', updateStickyTop);
        };
    }, []);

    return (
        <section
            id={id}
            ref={sheetRef}
            style={{ top: stickyTop }}
            className={cn(
                'sticky overflow-hidden',
                lifted &&
                    '-mt-10 rounded-t-[32px] shadow-[0_-24px_60px_-24px_rgba(0,0,0,0.35)] sm:rounded-t-[44px]',
                className,
            )}
        >
            {children}
        </section>
    );
}
