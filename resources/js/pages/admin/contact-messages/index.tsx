import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';
import {
    destroy,
    index as messages,
    update,
} from '@/routes/admin/contact-messages';

type Message = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    subject: string | null;
    message: string;
    isRead: boolean;
    repliedAt: string | null;
    createdAt: string | null;
};

type Props = {
    messages: Paginator<Message>;
    filters: { q: string; unread: boolean };
};

export default function ContactMessagesIndex({
    messages: paginated,
    filters,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Contact inbox" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Contact inbox"
                    description="Messages sent from the public hotel site."
                />
                <Form
                    {...messages.form(slug)}
                    method="get"
                    className="flex flex-wrap items-center gap-2"
                >
                    <Input
                        name="q"
                        defaultValue={filters.q}
                        placeholder="Search messages…"
                        className="max-w-sm"
                    />
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            name="unread"
                            value="1"
                            defaultChecked={filters.unread}
                        />{' '}
                        Unread only
                    </label>
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                    <Button asChild variant="ghost">
                        <Link href={messages.url(slug)}>Clear</Link>
                    </Button>
                </Form>

                <div className="space-y-3">
                    {paginated.data.length === 0 ? (
                        <p className="theme-card p-6 text-center text-muted-foreground">
                            No messages found.
                        </p>
                    ) : (
                        paginated.data.map((message) => (
                            <div key={message.id} className="theme-card p-4">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p className="font-medium">
                                            {message.name}{' '}
                                            <span className="text-muted-foreground">
                                                · {message.email}
                                            </span>
                                        </p>
                                        <p className="text-sm">
                                            {message.subject ?? '(no subject)'}
                                        </p>
                                        <p className="mt-2 text-sm whitespace-pre-wrap">
                                            {message.message}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {message.createdAt}
                                            {message.repliedAt
                                                ? ` · replied ${message.repliedAt}`
                                                : ''}
                                        </p>
                                    </div>
                                    <Badge
                                        variant={
                                            message.isRead
                                                ? 'secondary'
                                                : 'default'
                                        }
                                    >
                                        {message.isRead ? 'Read' : 'Unread'}
                                    </Badge>
                                </div>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <Form {...update.form([slug, message.id])}>
                                        {({ processing }) => (
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="is_read"
                                                    value="1"
                                                />
                                                <Button
                                                    type="submit"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={processing}
                                                >
                                                    Mark read
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                    {!message.repliedAt ? (
                                        <Form
                                            {...update.form([slug, message.id])}
                                        >
                                            {({ processing }) => (
                                                <>
                                                    <input
                                                        type="hidden"
                                                        name="is_read"
                                                        value="1"
                                                    />
                                                    <input
                                                        type="hidden"
                                                        name="replied"
                                                        value="1"
                                                    />
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={processing}
                                                    >
                                                        Mark replied
                                                    </Button>
                                                </>
                                            )}
                                        </Form>
                                    ) : null}
                                    <Form {...destroy.form([slug, message.id])}>
                                        {({ processing }) => (
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="destructive"
                                                disabled={processing}
                                            >
                                                Delete
                                            </Button>
                                        )}
                                    </Form>
                                </div>
                            </div>
                        ))
                    )}
                </div>
                <PaginationControls
                    links={paginated.links}
                    from={paginated.from}
                    to={paginated.to}
                    total={paginated.total}
                    label="messages"
                />
            </div>
        </>
    );
}

ContactMessagesIndex.layout = { breadcrumbs: [{ title: 'Contact inbox' }] };
