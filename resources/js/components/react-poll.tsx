import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';

/**
 * Drives background work from the browser instead of Lerd workers:
 * every 30s (while a staff tab is open and visible) POSTs to the local
 * react-poll endpoint, which runs due scheduled tasks, syncs online
 * bookings/orders for this hotel, and drains the jobs queue. The page
 * only reloads when the server reports something actually changed.
 */
export default function ReactPoll() {
    const slug = useCurrentTeamSlug();
    const inFlight = useRef(false);

    useEffect(() => {
        if (!slug) {
            return;
        }

        let cancelled = false;

        const poll = async () => {
            if (inFlight.current || document.hidden) {
                return;
            }

            inFlight.current = true;

            try {
                const token = document.cookie
                    .split('; ')
                    .find((row) => row.startsWith('XSRF-TOKEN='))
                    ?.split('=')[1];

                const response = await fetch(`/${slug}/react-poll`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        ...(token
                            ? { 'X-XSRF-TOKEN': decodeURIComponent(token) }
                            : {}),
                    },
                });

                if (!response.ok) {
                    return;
                }

                const data = (await response.json()) as {
                    changed?: boolean;
                };

                if (data.changed && !cancelled && !document.hidden) {
                    router.reload();
                }
            } catch {
                // Polling is best-effort background work; stay silent.
            } finally {
                inFlight.current = false;
            }
        };

        const onVisibilityChange = () => {
            if (!document.hidden) {
                void poll();
            }
        };

        void poll();
        const timer = window.setInterval(() => void poll(), 30_000);
        document.addEventListener('visibilitychange', onVisibilityChange);

        return () => {
            cancelled = true;
            window.clearInterval(timer);
            document.removeEventListener(
                'visibilitychange',
                onVisibilityChange,
            );
        };
    }, [slug]);

    return null;
}
