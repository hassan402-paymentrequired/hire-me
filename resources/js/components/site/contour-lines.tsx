/** Soft lime contour lines for dark brand headers. */
export function ContourLines() {
    return (
        <svg
            className="pointer-events-none absolute inset-0 size-full"
            viewBox="0 0 1440 900"
            preserveAspectRatio="xMidYMid slice"
            aria-hidden
        >
            <g fill="none" stroke="#C8F169" strokeWidth="1.2">
                {[0, 1, 2, 3, 4, 5, 6].map((index) => (
                    <path
                        key={index}
                        opacity={0.16 - index * 0.016}
                        d={`M-40 ${760 - index * 60} C ${180 + index * 10} ${640 - index * 60}, ${360 + index * 10} ${820 - index * 60}, ${600 + index * 10} ${700 - index * 60} S ${1000 + index * 10} ${520 - index * 60}, ${1220 + index * 10} ${640 - index * 60} S 1480 ${700 - index * 60}, 1500 ${620 - index * 60}`}
                    />
                ))}
                {[150, 220, 290].map((radius, index) => (
                    <ellipse
                        key={radius}
                        opacity={0.12 - index * 0.02}
                        cx="1180"
                        cy="190"
                        rx={radius}
                        ry={radius * 0.6}
                    />
                ))}
            </g>
        </svg>
    );
}
