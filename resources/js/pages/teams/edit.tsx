import { Form, Head, router } from '@inertiajs/react';
import { ChevronDown, Mail, UserPlus, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import CancelInvitationModal from '@/components/cancel-invitation-modal';
import DeleteTeamModal from '@/components/delete-team-modal';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import InviteMemberModal from '@/components/invite-member-modal';
import RemoveMemberModal from '@/components/remove-member-modal';
import PaginationControls from '@/components/pagination-controls';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useInitials } from '@/hooks/use-initials';
import { edit, index, update } from '@/routes/teams';
import { update as updateMember } from '@/routes/teams/members';
import type {
    RoleOption,
    Team,
    TeamInvitation,
    TeamMember,
    TeamPermissions,
} from '@/types';
import type { Paginator } from '@/types/wallets';

type Props = {
    team: Team;
    members: Paginator<TeamMember>;
    invitations: Paginator<TeamInvitation>;
    teamPermissions: TeamPermissions;
    availableRoles: RoleOption[];
};

export default function TeamEdit({
    team,
    members,
    invitations,
    teamPermissions,
    availableRoles,
}: Props) {
    const getInitials = useInitials();

    const [inviteDialogOpen, setInviteDialogOpen] = useState(false);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
    const [removeMemberDialogOpen, setRemoveMemberDialogOpen] = useState(false);
    const [memberToRemove, setMemberToRemove] = useState<TeamMember | null>(
        null,
    );
    const [cancelInvitationDialogOpen, setCancelInvitationDialogOpen] =
        useState(false);
    const [invitationToCancel, setInvitationToCancel] =
        useState<TeamInvitation | null>(null);

    const pageTitle = useMemo(
        () =>
            teamPermissions.canUpdateTeam
                ? `Edit ${team.name}`
                : `View ${team.name}`,
        [teamPermissions.canUpdateTeam, team.name],
    );

    const updateMemberRole = (member: TeamMember, newRole: string) => {
        router.visit(updateMember([team.slug, member.id]), {
            data: { role: newRole },
            preserveScroll: true,
        });
    };

    const confirmRemoveMember = (member: TeamMember) => {
        setMemberToRemove(member);
        setRemoveMemberDialogOpen(true);
    };

    const confirmCancelInvitation = (invitation: TeamInvitation) => {
        setInvitationToCancel(invitation);
        setCancelInvitationDialogOpen(true);
    };

    return (
        <>
            <Head title={pageTitle} />

            <h1 className="sr-only">{pageTitle}</h1>

            <div className="flex flex-col space-y-10">
                <div className="space-y-6">
                    {teamPermissions.canUpdateTeam ? (
                        <>
                            <Heading
                                variant="small"
                                title="Hotel settings"
                                description="Update your hotel profile, contact details and booking defaults"
                            />

                            <Form
                                {...update.form(team.slug)}
                                className="space-y-8"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid gap-4 md:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="name">
                                                    Hotel name
                                                </Label>
                                                <Input
                                                    id="name"
                                                    name="name"
                                                    data-test="team-name-input"
                                                    defaultValue={team.name}
                                                    required
                                                />
                                                <InputError
                                                    message={errors.name}
                                                />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="email">
                                                    Contact email
                                                </Label>
                                                <Input
                                                    id="email"
                                                    name="email"
                                                    type="email"
                                                    defaultValue={
                                                        team.email ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.email}
                                                />
                                            </div>

                                            <div className="grid gap-2 md:col-span-2">
                                                <Label htmlFor="description">
                                                    Description
                                                </Label>
                                                <Textarea
                                                    id="description"
                                                    name="description"
                                                    defaultValue={
                                                        team.description ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.description}
                                                />
                                            </div>

                                            <div className="grid gap-2 md:col-span-2">
                                                <Label htmlFor="address">
                                                    Address
                                                </Label>
                                                <Input
                                                    id="address"
                                                    name="address"
                                                    defaultValue={
                                                        team.address ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.address}
                                                />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="city">
                                                    City
                                                </Label>
                                                <Input
                                                    id="city"
                                                    name="city"
                                                    defaultValue={
                                                        team.city ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.city}
                                                />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="state">
                                                    State / region
                                                </Label>
                                                <Input
                                                    id="state"
                                                    name="state"
                                                    defaultValue={
                                                        team.state ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.state}
                                                />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="country">
                                                    Country
                                                </Label>
                                                <Input
                                                    id="country"
                                                    name="country"
                                                    defaultValue={
                                                        team.country ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.country}
                                                />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="phone">
                                                    Phone
                                                </Label>
                                                <Input
                                                    id="phone"
                                                    name="phone"
                                                    defaultValue={
                                                        team.phone ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.phone}
                                                />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="website">
                                                    Website
                                                </Label>
                                                <Input
                                                    id="website"
                                                    name="website"
                                                    type="url"
                                                    defaultValue={
                                                        team.website ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.website}
                                                />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="star_rating">
                                                    Star rating
                                                </Label>
                                                <Input
                                                    id="star_rating"
                                                    name="star_rating"
                                                    type="number"
                                                    min={1}
                                                    max={5}
                                                    defaultValue={
                                                        team.starRating ?? ''
                                                    }
                                                />
                                                <InputError
                                                    message={errors.star_rating}
                                                />
                                            </div>
                                        </div>

                                        <div className="space-y-4">
                                            <h3 className="text-sm font-medium">
                                                Booking defaults
                                            </h3>

                                            <div className="grid gap-4 md:grid-cols-2">
                                                <div className="grid gap-2">
                                                    <Label htmlFor="currency">
                                                        Currency
                                                    </Label>
                                                    <Input
                                                        id="currency"
                                                        name="currency"
                                                        maxLength={3}
                                                        defaultValue={
                                                            team.currency
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.currency
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="timezone">
                                                        Timezone
                                                    </Label>
                                                    <Input
                                                        id="timezone"
                                                        name="timezone"
                                                        defaultValue={
                                                            team.timezone
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.timezone
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="tax_percent">
                                                        Tax (%)
                                                    </Label>
                                                    <Input
                                                        id="tax_percent"
                                                        name="tax_percent"
                                                        type="number"
                                                        step="0.01"
                                                        min={0}
                                                        max={100}
                                                        defaultValue={
                                                            team.taxPercent
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.tax_percent
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="show_tax">
                                                        Tax visibility
                                                    </Label>
                                                    <label className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm">
                                                        <input
                                                            type="hidden"
                                                            name="show_tax"
                                                            value="0"
                                                        />
                                                        <input
                                                            id="show_tax"
                                                            name="show_tax"
                                                            type="checkbox"
                                                            value="1"
                                                            defaultChecked={
                                                                team.showTax
                                                            }
                                                            className="h-4 w-4 rounded border-input"
                                                        />
                                                        Show tax on public
                                                        booking
                                                    </label>
                                                    <InputError
                                                        message={
                                                            errors.show_tax
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="service_charge_percent">
                                                        Service charge (%)
                                                    </Label>
                                                    <Input
                                                        id="service_charge_percent"
                                                        name="service_charge_percent"
                                                        type="number"
                                                        step="0.01"
                                                        min={0}
                                                        max={100}
                                                        defaultValue={
                                                            team.serviceChargePercent
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.service_charge_percent
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="show_service_charge">
                                                        Service charge
                                                        visibility
                                                    </Label>
                                                    <label className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm">
                                                        <input
                                                            type="hidden"
                                                            name="show_service_charge"
                                                            value="0"
                                                        />
                                                        <input
                                                            id="show_service_charge"
                                                            name="show_service_charge"
                                                            type="checkbox"
                                                            value="1"
                                                            defaultChecked={
                                                                team.showServiceCharge
                                                            }
                                                            className="h-4 w-4 rounded border-input"
                                                        />
                                                        Show service charge on
                                                        public booking
                                                    </label>
                                                    <InputError
                                                        message={
                                                            errors.show_service_charge
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="check_in_time">
                                                        Check-in time
                                                    </Label>
                                                    <Input
                                                        id="check_in_time"
                                                        name="check_in_time"
                                                        type="time"
                                                        defaultValue={
                                                            team.checkInTime
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.check_in_time
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="check_out_time">
                                                        Check-out time
                                                    </Label>
                                                    <Input
                                                        id="check_out_time"
                                                        name="check_out_time"
                                                        type="time"
                                                        defaultValue={
                                                            team.checkOutTime
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.check_out_time
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2 md:col-span-2">
                                                    <Label htmlFor="policies">
                                                        House policies
                                                    </Label>
                                                    <Textarea
                                                        id="policies"
                                                        name="policies"
                                                        defaultValue={
                                                            team.policies ?? ''
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.policies
                                                        }
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        <div className="space-y-4">
                                            <h3 className="text-sm font-medium">
                                                Website &amp; visibility
                                            </h3>

                                            <div className="grid gap-4 md:grid-cols-2">
                                                <div className="grid gap-2">
                                                    <Label htmlFor="status">
                                                        Status
                                                    </Label>
                                                    <select
                                                        id="status"
                                                        name="status"
                                                        defaultValue={
                                                            team.status
                                                        }
                                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none dark:bg-input/30"
                                                    >
                                                        <option value="active">
                                                            Active
                                                        </option>
                                                        <option value="suspended">
                                                            Suspended
                                                        </option>
                                                        <option value="archived">
                                                            Archived
                                                        </option>
                                                    </select>
                                                    <InputError
                                                        message={errors.status}
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="primary_color">
                                                        Brand colour
                                                    </Label>
                                                    <Input
                                                        id="primary_color"
                                                        name="primary_color"
                                                        placeholder="#0f766e"
                                                        defaultValue={
                                                            team.primaryColor ??
                                                            ''
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.primary_color
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="seo_title">
                                                        SEO title
                                                    </Label>
                                                    <Input
                                                        id="seo_title"
                                                        name="seo_title"
                                                        defaultValue={
                                                            team.seoTitle ?? ''
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.seo_title
                                                        }
                                                    />
                                                </div>

                                                <div className="grid gap-2 md:col-span-2">
                                                    <Label htmlFor="seo_description">
                                                        SEO description
                                                    </Label>
                                                    <Textarea
                                                        id="seo_description"
                                                        name="seo_description"
                                                        defaultValue={
                                                            team.seoDescription ??
                                                            ''
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.seo_description
                                                        }
                                                    />
                                                </div>

                                                <div className="flex items-center gap-2 md:col-span-2">
                                                    <input
                                                        type="hidden"
                                                        name="is_public"
                                                        value="0"
                                                    />
                                                    <input
                                                        id="is_public"
                                                        name="is_public"
                                                        type="checkbox"
                                                        value="1"
                                                        defaultChecked={
                                                            team.isPublic
                                                        }
                                                        className="size-4 rounded border border-input shadow-xs"
                                                    />
                                                    <Label htmlFor="is_public">
                                                        Publish this hotel's
                                                        public site
                                                    </Label>
                                                    <InputError
                                                        message={
                                                            errors.is_public
                                                        }
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-4">
                                            <Button
                                                type="submit"
                                                data-test="team-save-button"
                                                disabled={processing}
                                            >
                                                Save
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </>
                    ) : (
                        <>
                            <Heading variant="small" title={team.name} />
                        </>
                    )}
                </div>

                <div className="space-y-6">
                    <div className="flex items-center justify-between">
                        <Heading
                            variant="small"
                            title="Staff"
                            description={
                                teamPermissions.canCreateInvitation
                                    ? 'Manage who works at this hotel'
                                    : ''
                            }
                        />

                        {teamPermissions.canCreateInvitation ? (
                            <Button
                                data-test="invite-member-button"
                                onClick={() => setInviteDialogOpen(true)}
                            >
                                <UserPlus /> Invite staff
                            </Button>
                        ) : null}
                    </div>

                    <div className="space-y-3">
                        {members.data.map((member) => (
                            <div
                                key={member.id}
                                data-test="member-row"
                                className="theme-card flex items-center justify-between p-4"
                            >
                                <div className="flex items-center gap-4">
                                    <Avatar className="h-10 w-10">
                                        {member.avatar ? (
                                            <AvatarImage
                                                src={member.avatar}
                                                alt={member.name}
                                            />
                                        ) : null}
                                        <AvatarFallback>
                                            {getInitials(member.name)}
                                        </AvatarFallback>
                                    </Avatar>
                                    <div>
                                        <div className="font-medium">
                                            {member.name}
                                        </div>
                                        <div className="text-sm text-muted-foreground">
                                            {member.email}
                                        </div>
                                    </div>
                                </div>

                                <div className="flex items-center gap-2">
                                    {member.role !== 'owner' &&
                                    teamPermissions.canUpdateMember ? (
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    data-test="member-role-trigger"
                                                >
                                                    {member.role_label}
                                                    <ChevronDown className="ml-2 h-4 w-4 opacity-50" />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent>
                                                {availableRoles.map((role) => (
                                                    <DropdownMenuItem
                                                        key={role.value}
                                                        data-test="member-role-option"
                                                        onSelect={() =>
                                                            updateMemberRole(
                                                                member,
                                                                role.value,
                                                            )
                                                        }
                                                    >
                                                        {role.label}
                                                    </DropdownMenuItem>
                                                ))}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    ) : (
                                        <Badge variant="secondary">
                                            {member.role_label}
                                        </Badge>
                                    )}

                                    {member.role !== 'owner' &&
                                    teamPermissions.canTransferOwnership ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            data-test="member-transfer-ownership-button"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        `Transfer ownership of ${team.name} to ${member.name}? You will become a manager.`,
                                                    )
                                                ) {
                                                    router.post(
                                                        `/settings/teams/${team.slug}/members/${member.id}/transfer-ownership`,
                                                    );
                                                }
                                            }}
                                        >
                                            Transfer ownership
                                        </Button>
                                    ) : null}

                                    {member.role !== 'owner' &&
                                    teamPermissions.canRemoveMember ? (
                                        <TooltipProvider>
                                            <Tooltip>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        data-test="member-remove-button"
                                                        onClick={() =>
                                                            confirmRemoveMember(
                                                                member,
                                                            )
                                                        }
                                                    >
                                                        <X className="h-4 w-4" />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    <p>Remove staff</p>
                                                </TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    ) : null}
                                </div>
                            </div>
                        ))}
                    </div>
                    <PaginationControls
                        links={members.links}
                        from={members.from}
                        to={members.to}
                        total={members.total}
                        label="staff members"
                        ariaLabel="Staff member pagination"
                    />
                </div>

                {invitations.total ? (
                    <div className="space-y-6">
                        <Heading
                            variant="small"
                            title="Pending invitations"
                            description="Invitations that haven't been accepted yet"
                        />

                        <div className="space-y-3">
                            {invitations.data.map((invitation) => (
                                <div
                                    key={invitation.code}
                                    data-test="invitation-row"
                                    className="theme-card flex items-center justify-between p-4"
                                >
                                    <div className="flex items-center gap-4">
                                        <div className="flex h-10 w-10 items-center justify-center rounded-full bg-muted">
                                            <Mail className="h-5 w-5 text-muted-foreground" />
                                        </div>
                                        <div>
                                            <div className="font-medium">
                                                {invitation.email}
                                            </div>
                                            <div className="text-sm text-muted-foreground">
                                                {invitation.role_label}
                                            </div>
                                        </div>
                                    </div>

                                    {teamPermissions.canCancelInvitation ? (
                                        <TooltipProvider>
                                            <Tooltip>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        data-test="invitation-cancel-button"
                                                        onClick={() =>
                                                            confirmCancelInvitation(
                                                                invitation,
                                                            )
                                                        }
                                                    >
                                                        <X className="h-4 w-4" />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    <p>Cancel invitation</p>
                                                </TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    ) : null}
                                </div>
                            ))}
                        </div>
                        <PaginationControls
                            links={invitations.links}
                            from={invitations.from}
                            to={invitations.to}
                            total={invitations.total}
                            label="pending invitations"
                            ariaLabel="Invitation pagination"
                        />
                    </div>
                ) : null}

                {teamPermissions.canDeleteTeam && !team.isPersonal ? (
                    <div className="space-y-6">
                        <Heading
                            variant="small"
                            title="Delete hotel"
                            description="Permanently archive and delete this hotel"
                        />
                        <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                            <div className="relative space-y-0.5 text-red-600 dark:text-red-100">
                                <p className="font-medium">Warning</p>
                                <p className="text-sm">
                                    Please proceed with caution, this cannot be
                                    undone.
                                </p>
                            </div>
                            <Button
                                variant="destructive"
                                data-test="delete-team-button"
                                onClick={() => setDeleteDialogOpen(true)}
                            >
                                Delete hotel
                            </Button>
                        </div>
                    </div>
                ) : null}
            </div>

            {teamPermissions.canCreateInvitation ? (
                <InviteMemberModal
                    team={team}
                    availableRoles={availableRoles}
                    open={inviteDialogOpen}
                    onOpenChange={setInviteDialogOpen}
                />
            ) : null}

            <RemoveMemberModal
                team={team}
                member={memberToRemove}
                open={removeMemberDialogOpen}
                onOpenChange={setRemoveMemberDialogOpen}
            />

            <CancelInvitationModal
                team={team}
                invitation={invitationToCancel}
                open={cancelInvitationDialogOpen}
                onOpenChange={setCancelInvitationDialogOpen}
            />

            {teamPermissions.canDeleteTeam && !team.isPersonal ? (
                <DeleteTeamModal
                    team={team}
                    open={deleteDialogOpen}
                    onOpenChange={setDeleteDialogOpen}
                />
            ) : null}
        </>
    );
}

TeamEdit.layout = (props: { team: { name: string; slug: string } }) => ({
    breadcrumbs: [
        {
            title: 'Hotels',
            href: index(),
        },
        {
            title: props.team.name,
            href: edit(props.team.slug),
        },
    ],
});
