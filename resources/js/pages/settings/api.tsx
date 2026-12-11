import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';

type Props = {
    team: { id: number; name: string; slug: string };
    hasKey: boolean;
    keyHint: string | null;
    generatedKey: string | null;
    baseUrl: string;
};

export default function ApiSettings({
    team,
    hasKey,
    keyHint,
    generatedKey,
    baseUrl,
}: Props) {
    const [copied, setCopied] = useState(false);

    const copy = async (value: string) => {
        try {
            await navigator.clipboard.writeText(value);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            // Clipboard unavailable; the key remains selectable in the box.
        }
    };

    const slug = team.slug;

    return (
        <>
            <Head title="API access" />
            <Heading
                variant="small"
                title="API access"
                description={`A per-hotel API key for admin-side integrations talking to this hotel's data. The public guest endpoints (rooms, menu, booking, ordering) need no key.`}
            />

            <div className="space-y-6">
                <div className="rounded-xl border bg-card p-5">
                    <h3 className="font-medium">Hotel API key</h3>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Current key:{' '}
                        {hasKey ? (
                            <span className="font-mono">
                                {keyHint ?? '••••'}
                            </span>
                        ) : (
                            <span>No key generated yet</span>
                        )}
                    </p>

                    {generatedKey ? (
                        <div className="mt-4 rounded-lg border border-amber-500/40 bg-amber-500/10 p-4">
                            <p className="text-sm font-medium">
                                Copy your new API key now — it will not be shown
                                again.
                            </p>
                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                <code className="rounded bg-background px-3 py-2 font-mono text-sm break-all">
                                    {generatedKey}
                                </code>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => copy(generatedKey)}
                                >
                                    {copied ? 'Copied!' : 'Copy key'}
                                </Button>
                            </div>
                        </div>
                    ) : null}

                    <div className="mt-4 flex flex-wrap gap-2">
                        <Form
                            method="post"
                            action={`/settings/api/${slug}/generate`}
                            onSuccess={() => {}}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    onClick={(event) => {
                                        if (
                                            hasKey &&
                                            !window.confirm(
                                                'Generate a new key? The current key will stop working immediately.',
                                            )
                                        ) {
                                            event.preventDefault();
                                        }
                                    }}
                                >
                                    {hasKey ? 'Regenerate key' : 'Generate key'}
                                </Button>
                            )}
                        </Form>
                        {hasKey ? (
                            <Form
                                method="post"
                                action={`/settings/api/${slug}/revoke`}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                        onClick={(event) => {
                                            if (
                                                !window.confirm(
                                                    'Revoke this hotel’s API key? Admin API calls will stop working.',
                                                )
                                            ) {
                                                event.preventDefault();
                                            }
                                        }}
                                    >
                                        Revoke key
                                    </Button>
                                )}
                            </Form>
                        ) : null}
                    </div>
                </div>

                <div className="rounded-xl border bg-card p-5">
                    <h3 className="font-medium">Using the API</h3>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Base URL: <code className="font-mono">{baseUrl}</code>
                    </p>
                    <pre className="mt-3 overflow-x-auto rounded-lg bg-muted p-4 font-mono text-xs leading-relaxed">
                        {`# Public: browse rooms & menu (no key needed)
curl ${baseUrl}/hotels/${slug}/rooms
curl "${baseUrl}/hotels/${slug}/availability?check_in=2026-12-24&check_out=2026-12-26"

# Public: create a booking / food order
curl -X POST ${baseUrl}/hotels/${slug}/bookings -H "Content-Type: application/json" -d '{"room_type_id":1,"check_in":"2026-12-24","check_out":"2026-12-26","adults":2,"full_name":"Ada Guest","email":"ada@example.com"}'

# Admin: list this hotel's bookings
curl ${baseUrl}/admin/hotels/${slug}/bookings -H "X-Api-Key: ask_..."`}
                    </pre>
                    <p className="mt-3 text-xs text-muted-foreground">
                        Full endpoint reference (public booking, ordering,
                        reservations, tracking and admin reads) is in
                        docs/api.md in the project repository.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="mt-2"
                        onClick={() =>
                            router.visit(`/settings/api/${slug}`, {
                                preserveScroll: true,
                            })
                        }
                    >
                        Refresh status
                    </Button>
                </div>
            </div>
        </>
    );
}
