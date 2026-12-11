import type { Auth } from '@/types/auth';
import type { PublicHotel } from '@/types/public';
import type { Team } from '@/types/teams';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            locale: string;
            platformCoverUrl: string | null;
            auth: Auth;
            sidebarOpen: boolean;
            currentTeam: Team | null;
            teams: Team[];
            hotel: PublicHotel | null;
            wallet: {
                balance: number;
                currency: string;
                status: string;
                url: string;
            } | null;
            isSuperAdmin: boolean;
            isHotelOwner: boolean;
            permissions: Record<string, boolean>;
            [key: string]: unknown;
        };
    }
}
