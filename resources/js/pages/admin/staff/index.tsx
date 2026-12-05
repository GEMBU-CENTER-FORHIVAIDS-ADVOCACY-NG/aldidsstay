import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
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
} from '@/routes/admin/staff';
import { destroy as cancelInvitation } from '@/routes/admin/staff/invitations';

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
    members: Member[];
    invitations: Invitation[];
    roles: Option[];
    permissions: {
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
    permissions,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Staff" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Staff"
                    description="Manage this hotel's team members and invitations."
                />

                {permissions.invite && (
                    <div className="theme-card p-4">
                        <h2 className="mb-3 font-medium">Invite staff</h2>
                        <Form
                            {...invite.form(slug)}
                            className="grid gap-3 md:grid-cols-3"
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
                                        />
                                        {errors.email && (
                                            <p className="text-sm text-destructive">
                                                {errors.email}
                                            </p>
                                        )}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="role">Role</Label>
                                        <select
                                            id="role"
                                            name="role"
                                            className="rounded-md border bg-background px-3 py-2 text-sm"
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
                                    </div>
                                    <div className="flex items-end">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="w-full"
                                        >
                                            Send invitation
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </div>
                )}

                <div className="theme-table-wrap">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3">Name</th>
                                <th className="px-4 py-3">Email</th>
                                <th className="px-4 py-3">Role</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {members.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={4}
                                    >
                                        No staff yet.
                                    </td>
                                </tr>
                            ) : (
                                members.map((member) => (
                                    <tr key={member.id} className="border-t">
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
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {member.email}
                                        </td>
                                        <td className="px-4 py-3">
                                            {permissions.update &&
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
                                                                    (role) => (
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
                                            {permissions.remove &&
                                                member.role !== 'owner' &&
                                                !member.isSelf && (
                                                    <Form
                                                        {...destroy.form([
                                                            slug,
                                                            member.id,
                                                        ])}
                                                    >
                                                        {({ processing }) => (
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

                <div className="theme-table-wrap">
                    <div className="border-b px-4 py-3 font-medium">
                        Pending invitations
                    </div>
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3">Email</th>
                                <th className="px-4 py-3">Role</th>
                                <th className="px-4 py-3">Expires</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {invitations.length === 0 ? (
                                <tr>
                                    <td
                                        className="px-4 py-8 text-center text-muted-foreground"
                                        colSpan={4}
                                    >
                                        No pending invitations.
                                    </td>
                                </tr>
                            ) : (
                                invitations.map((invitation) => (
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
                                            {permissions.cancelInvite && (
                                                <Form
                                                    {...cancelInvitation.form([
                                                        slug,
                                                        invitation.code,
                                                    ])}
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
