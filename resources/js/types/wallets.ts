export type Option = {
    value: string;
    label: string;
};

export type WalletSummary = {
    id: number;
    balance: number;
    currency: string;
    status: string;
    statusLabel: string;
    freezeReason?: string | null;
    hasPin?: boolean;
};

export type WalletTransactionData = {
    id: number;
    reference: string;
    type: string;
    category: string;
    categoryLabel: string;
    amount: number;
    balanceAfter: number;
    description: string | null;
    createdAt: string;
    source?: string | null;
    createdBy?: string | null;
};

export type WalletTopupData = {
    id: number;
    amount: number;
    bonus: number;
    status: string;
    statusLabel: string;
    createdAt: string;
    provider?: string | null;
};

export type WalletAdjustmentData = {
    id: number;
    type: string;
    amount: number;
    reason: string;
    requestedBy?: string | null;
    approvedBy?: string | null;
    status: string;
};

export type WalletRules = {
    enabled: boolean;
    minTopup: number;
    maxTopup: number;
    maxBalance: number;
    dailySpendLimit: number;
    perTransactionLimit: number;
    requiresPin: boolean;
    refundToWalletDefault: boolean;
    bonusRules: Array<{ min: number; bonus: number; percent: number | null }>;
};

export type Paginator<T> = {
    data: T[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    meta?: { total?: number; from?: number; to?: number };
};
