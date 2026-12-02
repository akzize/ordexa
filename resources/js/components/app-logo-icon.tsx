import type { SVGAttributes } from 'react';

/**
 * The Ordexa layered mark (public/assets/g8.svg). Brand colours are fixed so the
 * mark reads the same on light and dark surfaces; size it with className.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="-4 -1 58 57"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            focusable="false"
            {...props}
        >
            <path d="M25 0 L50 13 L25 26 L0 13 Z" fill="#A78BFA" />
            <path
                d="M0 24 L25 37 L50 24"
                stroke="#8B5CF6"
                strokeWidth="7"
                strokeLinejoin="round"
                fill="none"
            />
            <path
                d="M0 38 L25 51 L50 38"
                stroke="#6D28D9"
                strokeWidth="7"
                strokeLinejoin="round"
                fill="none"
            />
        </svg>
    );
}
