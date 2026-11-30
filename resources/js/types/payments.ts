export type PaymentMode = 'test' | 'live';

export type PaymentProvider = 'paystack' | 'flutterwave';

export type PaymentGatewayMode = {
    provider: PaymentProvider;
    label: string;
    mode: PaymentMode;
    isEnabled: boolean;
    isDefault: boolean;
    publicKey: string | null;
    secretMasked: string | null;
    webhookSecretMasked: string | null;
    configured: boolean;
};

export type PaymentGatewaySettings = {
    provider: PaymentProvider;
    label: string;
    webhookUrl: string;
    activeMode: PaymentMode;
    modes: Record<PaymentMode, PaymentGatewayMode>;
};
