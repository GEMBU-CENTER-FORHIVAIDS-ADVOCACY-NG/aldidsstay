import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import {
    destroy,
    index as staff,
    invite,
    role as updateRole,
} from '@/routes/settings/staff';
import { destroy as cancelInvitation } from '@/routes/settings/staff/invitations';
import type { Paginator } from '@/types/wallets';

type Member = {
    id: number;
    name: string;
    email: string;
    role: string;
    roleLabel: string;
    isSelf: boolean;
};
type Invitation = {
    code: string;
    email: string;
    role: string;
    roleLabel: string;
    expiresAt: string | null;
};
type Option = { value: string; label: string };
type Props = {
    members: Paginator<Member>;
    invitations: Paginator<Invitation>;
    roles: Option[];
    staffPermissions: {
        update: boolean;
        remove: boolean;
        invite: boolean;
        cancelInvite: boolean;
    };
};

export default function StaffIndex({
    members,
    invitations,
    roles,
    staffPermissions,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Staff" />
            <div className="min-w-0 space-y-6">
                <Heading
                    title="Staff"
                    description="Manage this hotel's team members and invitations."
                />

                {staffPermissions.invite && (
                    <section
                        className="theme-card space-y-4 p-4 sm:p-5"
                        aria-labelledby="invite-staff-heading"
                    >
                        <div className="space-y-1">
                            <h2
                                id="invite-staff-heading"
                                className="font-semibold"
                            >
                                Invite staff
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Choose an email address and role for this team
                                member.
                            </p>
                        </div>
                        <Form
                            {...invite.form(slug)}
                            className="grid gap-4 md:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_auto] md:items-end"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="email">Email</Label>
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            required
                                            aria-invalid={Boolean(errors.email)}
                                            aria-describedby={
                                                errors.email
                                                    ? 'invite-email-error'
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id="invite-email-error"
                                            message={errors.email}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="role">Role</Label>
                                        <select
                                            id="role"
                                            name="role"
                                            required
                                            aria-invalid={Boolean(errors.role)}
                                            aria-describedby={
                                                errors.role
                                                    ? 'invite-role-error'
                                                    : undefined
                                            }
                                            className="h-10 w-full border bg-background px-3 text-sm"
                                        >
                                            {roles.map((role) => (
                                                <option
                                                    key={role.value}
                                                    value={role.value}
                                                >
                                                    {role.label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            id="invite-role-error"
                                            message={errors.role}
                                        />
                                    </div>
                                    <div className="flex items-end">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="w-full md:w-auto"
                                        >
                                            {processing
                                                ? 'Sending…'
                                                : 'Send invitation'}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </section>
                )}

                <section className="space-y-3" aria-labelledby="staff-heading">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <h2 id="staff-heading" className="font-semibold">
                                Staff members
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                People who currently have access to this team.
                            </p>
                        </div>
                        <Badge variant="secondary">
                            {members.total}{' '}
                            {members.total === 1 ? 'member' : 'members'}
                        </Badge>
                    </div>

                    <div className="theme-table-wrap">
                        <table className="w-full min-w-[700px] text-sm">
                            <caption className="sr-only">Staff members</caption>
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        Name
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Email
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Role
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {members.data.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={4}
                                        >
                                            No staff members to show.
                                        </td>
                                    </tr>
                                ) : (
                                    members.data.map((member) => (
                                        <tr
                                            key={member.id}
                                            className="border-t"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {member.name}
                                                {member.isSelf && (
                                                    <Badge
                                                        variant="secondary"
                                                        className="ml-2"
                                                    >
                                                        You
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                                {member.email}
                                            </td>
                                            <td className="px-4 py-3">
                                                {staffPermissions.update &&
                                                member.role !== 'owner' &&
                                                !member.isSelf ? (
                                                    <Form
                                                        {...updateRole.form([
                                                            slug,
                                                            member.id,
                                                        ])}
                                                        className="flex items-center gap-2"
                                                    >
                                                        {({ processing }) => (
                                                            <>
                                                                <select
                                                                    name="role"
                                                                    defaultValue={
                                                                        member.role
                                                                    }
                                                                    className="rounded-md border bg-background px-2 py-1 text-xs"
                                                                >
                                                                    {roles.map(
                                                                        (
                                                                            role,
                                                                        ) => (
                                                                            <option
                                                                                key={
                                                                                    role.value
                                                                                }
                                                                                value={
                                                                                    role.value
                                                                                }
                                                                            >
                                                                                {
                                                                                    role.label
                                                                                }
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </select>
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    type="submit"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                >
                                                                    Save
                                                                </Button>
                                                            </>
                                                        )}
                                                    </Form>
                                                ) : (
                                                    <Badge variant="outline">
                                                        {member.roleLabel}
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {staffPermissions.remove &&
                                                    member.role !== 'owner' &&
                                                    !member.isSelf && (
                                                        <Form
                                                            {...destroy.form([
                                                                slug,
                                                                member.id,
                                                            ])}
                                                        >
                                                            {({
                                                                processing,
                                                            }) => (
                                                                <Button
                                                                    size="sm"
                                                                    variant="destructive"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                >
                                                                    Remove
                                                                </Button>
                                                            )}
                                                        </Form>
                                                    )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                    <PaginationControls
                        links={members.links}
                        from={members.from}
                        to={members.to}
                        total={members.total}
                        label="staff members"
                        ariaLabel="Staff member pagination"
                    />
                </section>

                <section
                    className="space-y-3"
                    aria-labelledby="invitations-heading"
                >
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <h2
                                id="invitations-heading"
                                className="font-semibold"
                            >
                                Pending invitations
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Invitations that have not yet been accepted.
                            </p>
                        </div>
                        <Badge variant="secondary">
                            {invitations.total}{' '}
                            {invitations.total === 1
                                ? 'invitation'
                                : 'invitations'}
                        </Badge>
                    </div>

                    <div className="theme-table-wrap">
                        <table className="w-full min-w-[600px] text-sm">
                            <caption className="sr-only">
                                Pending invitations
                            </caption>
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        Email
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Role
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Expires
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {invitations.data.length === 0 ? (
                                    <tr>
                                        <td
                                            className="px-4 py-8 text-center text-muted-foreground"
                                            colSpan={4}
                                        >
                                            There are no pending invitations.
                                        </td>
                                    </tr>
                                ) : (
                                    invitations.data.map((invitation) => (
                                        <tr
                                            key={invitation.code}
                                            className="border-t"
                                        >
                                            <td className="px-4 py-3">
                                                {invitation.email}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant="outline">
                                                    {invitation.roleLabel}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {invitation.expiresAt ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {staffPermissions.cancelInvite && (
                                                    <Form
                                                        {...cancelInvitation.form(
                                                            [
                                                                slug,
                                                                invitation.code,
                                                            ],
                                                        )}
                                                    >
                                                        {({ processing }) => (
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    processing
                                                                }
                                                            >
                                                                Cancel
                                                            </Button>
                                                        )}
                                                    </Form>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                    <PaginationControls
                        links={invitations.links}
                        from={invitations.from}
                        to={invitations.to}
                        total={invitations.total}
                        label="pending invitations"
                        ariaLabel="Invitation pagination"
                    />
                </section>
            </div>
        </>
    );
}

StaffIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Staff',
            href: props.currentTeam ? staff.url(props.currentTeam.slug) : '/',
        },
    ],
});
