import { usePage } from '@inertiajs/react';

/**
 * The staff routes are always hotel-prefixed; keep the slug in one place so
 * generated Wayfinder URLs stay consistent across admin pages.
 */
export function useCurrentTeamSlug(): string {
    return usePage().props.currentTeam?.slug ?? '';
}
