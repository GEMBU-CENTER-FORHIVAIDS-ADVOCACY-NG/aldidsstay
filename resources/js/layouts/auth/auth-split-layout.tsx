import { Link, usePage } from '@inertiajs/react';
import {
    BedDouble,
    CalendarCheck,
    Star,
    UtensilsCrossed,
    Wallet,
} from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const FEATURES = [
    { icon: BedDouble, label: 'Rooms & suites' },
    { icon: UtensilsCrossed, label: 'Restaurant' },
    { icon: CalendarCheck, label: 'Easy booking' },
    { icon: Wallet, label: 'Hotel wallets' },
];

export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { platformCoverUrl, hotel } = usePage().props;
    const coverUrl = hotel?.coverUrl ?? platformCoverUrl;

    return (
        <div className="relative grid h-dvh flex-col items-center justify-center px-8 sm:px-0 lg:max-w-none lg:grid-cols-2 lg:px-0">
            {/* Left: picture + branding (desktop only) */}
            <div className="relative hidden h-full flex-col overflow-hidden bg-[#14201c] p-10 text-white lg:flex">
                {coverUrl ? (
                    <img
                        src={coverUrl}
                        alt=""
                        className="absolute inset-0 h-full w-full object-cover"
                    />
                ) : null}
                <div className="absolute inset-0 bg-gradient-to-t from-[#14201c] via-[#14201c]/55 to-[#14201c]/25" />

                <Link
                    href={home()}
                    className="relative z-20 flex items-center gap-3"
                >
                    <span className="flex aspect-square size-11 items-center justify-center rounded-xl bg-[#14201c]/90 ring-1 ring-white/25">
                        <AppLogoIcon className="size-6 fill-current text-[#c9a45c]" />
                    </span>
                    <span className="font-serif text-lg font-semibold tracking-[0.22em]">
                        ALDIDS<span className="text-[#c9a45c]">STAY</span>
                    </span>
                </Link>

                <div className="relative z-20 mt-auto space-y-6">
                    <div className="flex items-center gap-1 text-[#c9a45c]">
                        {Array.from({ length: 5 }, (_, index) => (
                            <Star key={index} className="size-4 fill-current" />
                        ))}
                    </div>
                    <h2 className="max-w-md font-serif text-4xl leading-tight font-semibold text-balance">
                        Stay, dine, and unwind — all in one place.
                    </h2>
                    <p className="max-w-md text-sm leading-relaxed text-white/75">
                        Book a room, reserve a table in the restaurant, order to
                        your room and manage everything from your account.
                    </p>

                    <div className="grid max-w-md grid-cols-2 gap-3">
                        {FEATURES.map((feature) => (
                            <div
                                key={feature.label}
                                className="flex items-center gap-3 rounded-xl bg-white/10 px-4 py-3 ring-1 ring-white/15 backdrop-blur-sm"
                            >
                                <feature.icon className="size-5 shrink-0 text-[#c9a45c]" />
                                <span className="text-sm font-medium">
                                    {feature.label}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {/* Right: form */}
            <div className="w-full lg:p-8">
                <div className="mx-auto flex w-full flex-col justify-center space-y-6 sm:w-[380px]">
                    <Link
                        href={home()}
                        className="relative z-20 flex items-center justify-center gap-3 lg:hidden"
                    >
                        <AppLogoIcon className="h-10 fill-current text-black sm:h-12 dark:text-white" />
                        <span className="font-serif text-lg font-semibold tracking-[0.22em]">
                            ALDIDS<span className="text-[#b08d3e]">STAY</span>
                        </span>
                    </Link>
                    <div className="flex flex-col items-start gap-2 text-left sm:items-center sm:text-center">
                        <h1 className="text-xl font-medium">{title}</h1>
                        <p className="text-sm text-balance text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
