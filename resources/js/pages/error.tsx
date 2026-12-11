import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

const MESSAGES: Record<number, { title: string; description: string }> = {
    403: {
        title: 'You do not have access to this page',
        description:
            'This area may be restricted to hotel staff, or the link may belong to another hotel.',
    },
    404: {
        title: 'Page not found',
        description:
            'The page, room, or hotel you are looking for could not be found. It may have been moved or is no longer available.',
    },
    419: {
        title: 'Session expired',
        description: 'Your session has expired. Please go back and try again.',
    },
    429: {
        title: 'Too many requests',
        description:
            'We are receiving too many requests right now. Please wait a moment and try again.',
    },
    500: {
        title: 'Something went wrong',
        description:
            'Our team has been notified. Please try again in a few minutes.',
    },
    503: {
        title: 'Temporarily unavailable',
        description:
            'We are completing maintenance. Please check back shortly.',
    },
};

export default function ErrorPage({ status }: { status: number }) {
    const message = MESSAGES[status] ?? MESSAGES[500];

    return (
        <>
            <Head title={`${status} — ${message.title}`} />
            <div className="flex min-h-screen flex-col items-center justify-center bg-background px-6 py-16 text-center text-foreground">
                <p className="text-6xl font-bold tracking-tight text-primary">
                    {status}
                </p>
                <h1 className="mt-4 text-2xl font-semibold">{message.title}</h1>
                <p className="mt-2 max-w-md text-muted-foreground">
                    {message.description}
                </p>
                <div className="mt-8 flex gap-3">
                    <Button asChild>
                        <Link href="/">Go to the homepage</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href="/h">Browse hotels</Link>
                    </Button>
                </div>
            </div>
        </>
    );
}
