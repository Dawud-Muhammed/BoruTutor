import type { keys } from '@/lib/localization.json';

type Schema = typeof keys;
// Server-supplied labels must refer to messages without placeholders.
export type LabelKey = {
    [K in keyof Schema]: Schema[K] extends null ? K : never;
}[keyof Schema];

export type Workspace = {
    category: 'member' | 'staff' | 'owner';
    ready: boolean;
    version: string;
    activities: LabelKey[];
    activity: LabelKey | null;
    canReview: boolean;
    canVerify: boolean;
    notice: LabelKey | null;
};

export type Ref = { id: number; name: string };
export type Page<T> = { data: T[]; page: number; last: number; total: number };
export const staffStatuses = [
    'active',
    'pending',
    'enrolling',
    'suspended',
    'cancelled',
] as const;
export type Staff = Ref & {
    mobile: string;
    status: (typeof staffStatuses)[number];
    version: number;
    expires: string | null;
};
export type Role = Ref & {
    description: string;
    version: number;
    archived: boolean;
    abilities: string[];
    assigned: Ref[];
};
export type Grant = {
    id: number;
    staff: Ref;
    role: Ref;
    abilities: LabelKey[];
    effective: LabelKey[];
} & ({ queue: Ref; record: null } | { queue: null; record: Ref });
export type Review = Ref & {
    queue: Ref;
    checked: string | null;
    canCheck: boolean;
};
export type Assignment = Ref & {
    queue: Ref;
    version: number;
    staff: Ref | null;
};
export type Permission = {
    code: string;
    name: LabelKey;
    description: LabelKey;
    group: LabelKey;
    sensitivity: LabelKey;
    scopes: LabelKey[];
    available: boolean;
    roles: Ref[];
};
export type Changes = Partial<
    Record<LabelKey, (LabelKey | number | `${number}`)[]>
>;
export type AuditEvent = {
    id: number;
    actor: LabelKey;
    actorId: number | null;
    action: LabelKey;
    target: LabelKey;
    reference: string | null;
    outcome: LabelKey;
    reason: LabelKey | null;
    before: Changes;
    after: Changes;
    time: string;
};
