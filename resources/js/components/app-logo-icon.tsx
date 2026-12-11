import type { SVGAttributes } from 'react';

export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg">
            <path d="M32 3.5 L33.6 8.4 L38.5 10 L33.6 11.6 L32 16.5 L30.4 11.6 L25.5 10 L30.4 8.4 Z" />
            <path
                fillRule="evenodd"
                clipRule="evenodd"
                d="M32 17 L50 52 L42.5 52 L39.2 44.6 L24.8 44.6 L21.5 52 L14 52 Z M32 30.5 L28.4 39 L35.6 39 Z"
            />
        </svg>
    );
}
