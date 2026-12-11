export type TeamRole =
    | 'owner'
    | 'manager'
    | 'receptionist'
    | 'waiter'
    | 'cashier'
    | 'kitchen';

export type HotelStatus = 'active' | 'suspended' | 'archived';

export type Team = {
    id: number;
    name: string;
    slug: string;
    isPersonal: boolean;
    description?: string | null;
    address?: string | null;
    city?: string | null;
    state?: string | null;
    country?: string | null;
    phone?: string | null;
    email?: string | null;
    website?: string | null;
    timezone?: string;
    currency?: string;
    starRating?: number | null;
    status?: HotelStatus;
    taxPercent?: string | number;
    showTax?: boolean;
    serviceChargePercent?: string | number;
    showServiceCharge?: boolean;
    checkInTime?: string;
    checkOutTime?: string;
    policies?: string | null;
    seoTitle?: string | null;
    seoDescription?: string | null;
    primaryColor?: string | null;
    isPublic?: boolean;
    role?: TeamRole;
    roleLabel?: string;
    isCurrent?: boolean;
};

export type TeamMember = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    role: TeamRole;
    role_label: string;
};

export type TeamInvitation = {
    code: string;
    email: string;
    role: TeamRole;
    role_label: string;
    created_at: string;
};

export type TeamInvitationContext = {
    code: string;
    teamName: string;
};

export type DashboardInvitation = {
    code: string;
    inviterName: string;
    team: {
        name: string;
        slug: string;
    };
};

export type TeamPermissions = {
    canUpdateTeam: boolean;
    canDeleteTeam: boolean;
    canAddMember: boolean;
    canUpdateMember: boolean;
    canRemoveMember: boolean;
    canCreateInvitation: boolean;
    canCancelInvitation: boolean;
    canTransferOwnership?: boolean;
};

export type RoleOption = {
    value: TeamRole;
    label: string;
};
