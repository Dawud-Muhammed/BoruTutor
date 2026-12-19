export type User = {
    id: number;
    name: string;
    email: string | null;
    mobile: string;
    mobile_verified: boolean;
};

export type Auth = {
    user: User | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type Verification = {
    purpose: 'registration' | 'recovery' | 'change' | 'legacy';
    mobile: string;
    resendAfter: number;
    deliveryFailed: boolean;
};
