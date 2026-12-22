import type { Source as MessageSource } from '@/components/messages/types';
import type { Desk } from '@/components/agreements/types';
import type { Kind } from '@/components/requests/terms';
import type { LabelKey } from '@/types/workspace';

export const states = {
    reserved: 'bkReserved',
    voluntary: 'bkVoluntary',
    confirmed: 'bkConfirmed',
    expired: 'bkExpiredState',
    cancelled: 'cancelled',
    replaced: 'bkReplaced',
    review: 'bkReviewState',
} as const;
export type Status = keyof typeof states;
type Side = 'customer' | 'tutor';
type Summary = {
    title: string;
    kind: Kind;
    tutor: string;
    role: Side | 'learner' | 'payer';
    timezone: string;
    format: LabelKey;
};
export type Slot = { startsAt: string; endsAt: string };
export type Appointment = Summary &
    Slot & {
        publicId: string;
        session: number;
        subjects: LabelKey[];
        status: Status;
        pending: boolean;
        cancelled: boolean;
    };
export type Listing = {
    items: Appointment[];
    page: number;
    last: number;
    ready: { publicId: string; title: string; revision: number }[];
};

export type Source = Summary & {
    agreement: string;
    revision: number;
    area?: LabelKey | null;
    customer?: string;
    approver?: string;
    payer?: string;
    learners?: Desk['source']['learners'];
    conditions?: string | null;
    total?: number | null;
};
export type Session = Slot & {
    session: number;
    allocation?: number | null;
    cancelled?: boolean;
    alternatives?: { date: string; time: string }[];
};
export type PreviewUnit = {
    unit: number;
    total: number;
    sessions: Session[];
    available: boolean;
    blocked?: LabelKey | null;
    booking?: string | null;
    renewal?: string | null;
};
export type Preview = Source & {
    expiryMinutes: number | null;
    units: PreviewUnit[];
};
export type Change = Slot & {
    id: string;
    session: number;
    status:
        | 'pending'
        | 'accepted'
        | 'declined'
        | 'withdrawn'
        | 'conflict'
        | 'cancelled';
    proposer: Side;
    proposedStart: string;
    proposedEnd: string;
    reason?: string | null;
    createdAt: string;
    available?: boolean;
};
export type Detail = Source & {
    messageContext?: MessageSource | null;
    version: number;
    unit: number;
    status: Status;
    start: string;
    end: string;
    serverNow: string;
    expiresAt?: string | null;
    canManage: boolean;
    canCancel: boolean;
    canRenew: boolean;
    sessions: Session[];
    changes?: Change[];
    cancellations?: {
        session: number | null;
        reason?: string | null;
        createdAt: string;
        review: boolean;
    }[];
    attempts?: { createdAt: string; status: Status }[];
};

type Propose = {
    operation: 'propose';
    session: number;
    date: string;
    time: string;
    reason?: string;
};
type Cancel = {
    operation: 'cancel';
    session?: number;
    reason: string;
    confirmed: true;
};
type Respond = { operation: 'accept' | 'decline' | 'withdraw'; change: string };
export type Decision = Propose | Cancel | Respond;
export type Controls = { busy: boolean; save: (decision: Decision) => void };
