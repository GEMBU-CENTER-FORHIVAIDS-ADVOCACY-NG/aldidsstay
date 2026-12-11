import { Form, Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type RoleRow = {
    value: string;
    label: string;
    permissions: string[];
    defaults: string[];
    customized: boolean;
    locked: boolean;
};

type Props = {
    team: { id: number; name: string; slug: string };
    roles: RoleRow[];
    allPermissions: Array<{ value: string; label: string }>;
};

export default function RoleSettings({ team, roles, allPermissions }: Props) {
    const assignable = roles.filter((role) => !role.locked);

    const resetRole = (role: string) => {
        if (
            window.confirm(`Reset the ${role} role to its default permissions?`)
        ) {
            router.post(`/settings/roles/${team.slug}/reset`, { role });
        }
    };

    return (
        <>
            <Head title="Roles & permissions" />
            <Heading
                variant="small"
                title="Roles & permissions"
                description={`Control what each staff role can do at ${team.name}. Changes apply immediately to every member with that role at this hotel. The Owner role always has every permission.`}
            />

            <Form
                method="put"
                action={`/settings/roles/${team.slug}`}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        {/* Role keys for the submitted matrix */}
                        {assignable.map((role, index) => (
                            <input
                                key={role.value}
                                type="hidden"
                                name={`roles[${index}][role]`}
                                value={role.value}
                            />
                        ))}

                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-2xl text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            Permission
                                        </th>
                                        {roles.map((role) => (
                                            <th
                                                key={role.value}
                                                className="px-3 py-3 text-center font-medium"
                                            >
                                                <span className="flex flex-col items-center gap-1">
                                                    <span>{role.label}</span>
                                                    {role.customized ? (
                                                        <Badge variant="secondary">
                                                            Customized
                                                        </Badge>
                                                    ) : null}
                                                    {role.locked ? (
                                                        <span className="text-[10px] font-normal text-muted-foreground">
                                                            Always full access
                                                        </span>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            className="text-[10px] font-normal text-muted-foreground underline underline-offset-2 hover:text-foreground"
                                                            onClick={() =>
                                                                resetRole(
                                                                    role.value,
                                                                )
                                                            }
                                                        >
                                                            Reset role
                                                        </button>
                                                    )}
                                                </span>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {allPermissions.map((permission) => (
                                        <tr
                                            key={permission.value}
                                            className="border-t"
                                        >
                                            <td className="px-4 py-2.5">
                                                <span className="font-medium">
                                                    {permission.label}
                                                </span>
                                                <span className="block font-mono text-[11px] text-muted-foreground">
                                                    {permission.value}
                                                </span>
                                            </td>
                                            {roles.map((role) => {
                                                const assignableIndex =
                                                    assignable.findIndex(
                                                        (entry) =>
                                                            entry.value ===
                                                            role.value,
                                                    );
                                                const ownerOnly =
                                                    permission.value ===
                                                    'team:transfer';

                                                return (
                                                    <td
                                                        key={role.value}
                                                        className="px-3 py-2.5 text-center"
                                                    >
                                                        {role.locked ? (
                                                            <input
                                                                type="checkbox"
                                                                checked
                                                                disabled
                                                                aria-label={`${permission.label} for ${role.label}`}
                                                            />
                                                        ) : (
                                                            <input
                                                                type="checkbox"
                                                                name={`roles[${assignableIndex}][permissions][]`}
                                                                value={
                                                                    permission.value
                                                                }
                                                                defaultChecked={role.permissions.includes(
                                                                    permission.value,
                                                                )}
                                                                disabled={
                                                                    ownerOnly
                                                                }
                                                                aria-label={`${permission.label} for ${role.label}`}
                                                            />
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <p className="text-xs text-muted-foreground">
                            Transferring hotel ownership stays owner-only and
                            cannot be granted to other roles. Removing a
                            permission takes effect on the member’s next
                            request.
                        </p>

                        {errors.roles && (
                            <p className="text-sm text-destructive">
                                {String(errors.roles)}
                            </p>
                        )}

                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" disabled={processing}>
                                Save role permissions
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={processing}
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            'Reset ALL roles at this hotel to their default permissions?',
                                        )
                                    ) {
                                        router.post(
                                            `/settings/roles/${team.slug}/reset`,
                                            {},
                                        );
                                    }
                                }}
                            >
                                Reset all to defaults
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
