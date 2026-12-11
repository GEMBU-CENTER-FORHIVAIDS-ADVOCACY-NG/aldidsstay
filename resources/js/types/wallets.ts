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
    canApprove?: boolean;
};

export type WalletWithdrawalData = {
    id: number;
    amount: number;
    status: string | null;
    statusLabel: string | null;
    bankName: string | null;
    accountNumber: string | null;
    accountName: string | null;
    reviewedBy: string | null;
    createdAt: string | null;
};

export type WalletRules = {
    enabled: boolean;
    minTopup: number;
    maxTopup: number;
    maxBalance: number;
    dailySpendLimit?: number | null;
    perTransactionLimit?: number | null;
    lowBalanceThreshold?: number | null;
    transfersEnabled?: boolean;
    withdrawalsEnabled?: boolean;
    adjustmentApprovalThreshold?: number | null;
    refundToWalletDefault: boolean;
    bonusRules: Array<{ min: number; bonus: number; percent: number | null }>;
};

export type Paginator<T> = {
    data: T[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    current_page?: number;
    from?: number | null;
    to?: number | null;
    total?: number;
    per_page?: number;
    meta?: { total?: number; from?: number; to?: number };
};
