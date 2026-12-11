import { Form, Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';

type Task = {
    id: number;
    room: string | null;
    roomType: string | null;
    roomStatus: string | null;
    bookingReference: string | null;
    assignedTo: string | null;
    assignedToId: number | null;
    status: string;
    statusLabel: string;
    priority: string;
    notes: string | null;
    dueAt: string | null;
    completedAt: string | null;
};

type Props = {
    tasks: Paginator<Task>;
    statuses: Array<{ value: string; label: string }>;
    rooms: Array<{ id: number; label: string }>;
    staff: Array<{ id: number; label: string }>;
    filters: { status: string };
    summary: { pending: number; inProgress: number; completedToday: number };
};

export default function HousekeepingIndex({
    tasks,
    statuses,
    rooms,
    staff,
    filters,
    summary,
}: Props) {
    const slug = useCurrentTeamSlug();

    const act = (task: Task, action: string, assignedTo?: number) => {
        router.post(`/${slug}/housekeeping/${task.id}/status`, {
            action,
            ...(assignedTo ? { assigned_to: assignedTo } : {}),
        });
    };

    return (
        <>
            <Head title="Housekeeping" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Housekeeping"
                    description="Cleaning tasks created automatically at check-out or when a room is marked for cleaning. Completing a task frees the room."
                />

                <div className="grid gap-3 sm:grid-cols-3">
                    <StatCard label="Pending" value={summary.pending} />
                    <StatCard label="In progress" value={summary.inProgress} />
                    <StatCard
                        label="Completed today"
                        value={summary.completedToday}
                    />
                </div>

                <div className="theme-card p-4">
                    <h2 className="mb-3 font-medium">New cleaning task</h2>
                    <Form
                        method="post"
                        action={`/${slug}/housekeeping`}
                        className="flex flex-wrap items-end gap-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="room_id">Room</Label>
                                    <select
                                        id="room_id"
                                        name="room_id"
                                        required
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        <option value="">Choose a room</option>
                                        {rooms.map((room) => (
                                            <option
                                                key={room.id}
                                                value={room.id}
                                            >
                                                {room.label}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.room_id && (
                                        <p className="text-sm text-destructive">
                                            {errors.room_id}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="priority">Priority</Label>
                                    <select
                                        id="priority"
                                        name="priority"
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        <option value="normal">Normal</option>
                                        <option value="low">Low</option>
                                        <option value="high">High</option>
                                        <option value="urgent">Urgent</option>
                                    </select>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="assigned_to">
                                        Assign to
                                    </Label>
                                    <select
                                        id="assigned_to"
                                        name="assigned_to"
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        <option value="">Unassigned</option>
                                        {staff.map((person) => (
                                            <option
                                                key={person.id}
                                                value={person.id}
                                            >
                                                {person.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="grid min-w-48 flex-1 gap-2">
                                    <Label htmlFor="notes">Notes</Label>
                                    <Input
                                        id="notes"
                                        name="notes"
                                        placeholder="Extra blankets, deep clean…"
                                    />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    Create task
                                </Button>
                            </>
                        )}
                    </Form>
                </div>

                <Form method="get" className="flex flex-wrap gap-2">
                    <select
                        name="status"
                        defaultValue={filters.status}
                        className="rounded-md border bg-background px-3 py-2 text-sm"
                        aria-label="Filter by status"
                    >
                        <option value="">All statuses</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                </Form>

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3">Room</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Assignee</th>
                                <th className="px-4 py-3">Due</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {tasks.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        No housekeeping tasks found.
                                    </td>
                                </tr>
                            ) : (
                                tasks.data.map((task) => (
                                    <tr
                                        key={task.id}
                                        className="border-t align-top"
                                    >
                                        <td className="px-4 py-3">
                                            <span className="font-medium">
                                                Room {task.room ?? '—'}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {task.roomType ?? ''} ·{' '}
                                                {task.roomStatus ?? ''}
                                                {task.bookingReference
                                                    ? ` · ${task.bookingReference}`
                                                    : ''}
                                                {task.notes
                                                    ? ` · ${task.notes}`
                                                    : ''}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant="secondary">
                                                {task.statusLabel}
                                            </Badge>
                                            <span className="block text-xs text-muted-foreground capitalize">
                                                {task.priority} priority
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            {task.assignedTo ?? 'Unassigned'}
                                            {[
                                                'pending',
                                                'in_progress',
                                            ].includes(task.status) && (
                                                <Form
                                                    method="post"
                                                    action={`/${slug}/housekeeping/${task.id}/status`}
                                                    className="mt-1 flex gap-1"
                                                >
                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="assign"
                                                    />
                                                    <select
                                                        name="assigned_to"
                                                        defaultValue={
                                                            task.assignedToId ??
                                                            ''
                                                        }
                                                        className="rounded-md border bg-background px-2 py-1 text-xs"
                                                        aria-label="Assign staff member"
                                                    >
                                                        <option value="">
                                                            Assign…
                                                        </option>
                                                        {staff.map((person) => (
                                                            <option
                                                                key={person.id}
                                                                value={
                                                                    person.id
                                                                }
                                                            >
                                                                {person.label}
                                                            </option>
                                                        ))}
                                                    </select>
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        Set
                                                    </Button>
                                                </Form>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            {task.completedAt ??
                                                task.dueAt ??
                                                '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap justify-end gap-1">
                                                {task.status === 'pending' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            act(task, 'start')
                                                        }
                                                    >
                                                        Start
                                                    </Button>
                                                )}
                                                {[
                                                    'pending',
                                                    'in_progress',
                                                ].includes(task.status) && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            act(
                                                                task,
                                                                'complete',
                                                            )
                                                        }
                                                    >
                                                        Complete &amp; free room
                                                    </Button>
                                                )}
                                                {task.status ===
                                                    'completed' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            act(task, 'inspect')
                                                        }
                                                    >
                                                        Inspect
                                                    </Button>
                                                )}
                                                {[
                                                    'pending',
                                                    'in_progress',
                                                ].includes(task.status) && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (
                                                                window.confirm(
                                                                    'Cancel this cleaning task?',
                                                                )
                                                            ) {
                                                                act(
                                                                    task,
                                                                    'cancel',
                                                                );
                                                            }
                                                        }}
                                                    >
                                                        Cancel
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                <PaginationControls
                    links={tasks.links}
                    from={tasks.from}
                    to={tasks.to}
                    total={tasks.total}
                    label="tasks"
                />
            </div>
        </>
    );
}

HousekeepingIndex.layout = { breadcrumbs: [{ title: 'Housekeeping' }] };
