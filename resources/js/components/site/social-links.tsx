import { cn } from '@/lib/utils';
import { Linkedin } from 'lucide-react';
import { type ComponentType, type SVGProps } from 'react';

function XLogo(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden {...props}>
            <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z" />
        </svg>
    );
}

interface SocialLink {
    label: string;
    href: string;
    icon: ComponentType<{ className?: string }>;
}

export const socialLinks: SocialLink[] = [
    {
        label: 'LinkedIn',
        href: 'https://www.linkedin.com/company/113095274/',
        icon: Linkedin,
    },
    { label: 'X', href: 'https://x.com/proxideck', icon: XLogo },
];

export function SocialLinks({ className }: { className?: string }) {
    return (
        <div className={cn('flex gap-2.5', className)}>
            {socialLinks.map(({ label, href, icon: Icon }) => (
                <a
                    key={label}
                    href={href}
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label={`Proxideck on ${label}`}
                    className="grid size-10 place-items-center rounded-full bg-white/6 text-white transition hover:bg-lime hover:text-forest"
                >
                    <Icon className="size-4" />
                </a>
            ))}
        </div>
    );
}
