import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import type { Paginator } from '@/types/wallets';

type Log = {
    id: number;
    action: string;
    description: string | null;
    user: string | null;
    ip: string | null;
    createdAt: string | null;
};

export default function AuditLogsIndex({
    logs,
    filters,
}: {
    logs: Paginator<Log>;
    filters: { action: string };
}) {
    return (
        <>
            <Head title="Audit logs" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Audit logs"
                    description="Staff and system activity for this hotel."
                />
                <form className="flex gap-3">
                    <Input
                        name="action"
                        defaultValue={filters.action}
                        placeholder="Filter by action..."
                        className="max-w-sm"
                    />
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                </form>
                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3">Time</th>
                                <th className="px-4 py-3">Action</th>
                                <th className="px-4 py-3">Description</th>
                                <th className="px-4 py-3">User</th>
                                <th className="px-4 py-3">IP</th>
                            </tr>
                        </thead>
                        <tbody>
                            {logs.data.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={5}
                                    >
                                        No audit logs.
                                    </td>
                                </tr>
                            ) : (
                                logs.data.map((log) => (
                                    <tr key={log.id} className="border-t">
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {log.createdAt}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs">
                                            {log.action}
                                        </td>
                                        <td className="px-4 py-3">
                                            {log.description ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {log.user ?? 'System'}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {log.ip ?? '—'}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <PaginationControls
                    links={logs.links}
                    from={logs.from}
                    to={logs.to}
                    total={logs.total}
                    label="audit logs"
                />
            </div>
        </>
    );
}

AuditLogsIndex.layout = { breadcrumbs: [{ title: 'Audit logs' }] };
