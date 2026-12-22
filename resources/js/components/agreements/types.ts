import type { Unit } from '@/components/profiles/lessons';
import type { Availability } from '@/components/requests/availability';
import type { Kind } from '@/components/requests/terms';
import type { Quote as Commission } from '@/components/workspace/commission-breakdown';
import type { LabelKey } from '@/types/workspace';

export const kinds = {
    self: 'workSingle',
    linked: 'workSingle',
    family: 'workFamily',
    group: 'workGroup',
} as const;
export const states = {
    prepare: 'agPrepare',
    draft: 'prDraft',
    awaiting: 'agWaiting',
    changes: 'agChanges',
    declined: 'familyDeclined',
    waiting: 'agPending',
    review: 'agReview',
    accepted: 'agAccepted',
    replaced: 'agReplaced',
    superseded: 'agSuperseded',
} as const;
export const arrangements = {
    written: 'agWritten',
    reading: 'agReading',
    breaks: 'agBreaks',
} as const;
export type Arrangement = keyof typeof arrangements;
export type Consent = { id: number; arrangements: Arrangement[] };
type Side = 'customer' | 'tutor';
type Parties = {
    customer: string;
    tutor: string;
    payer: string;
    approver: string;
};
export type Listing = {
    items: {
        publicId: string;
        title: string;
        side: Side;
        kind: Kind;
        status: keyof typeof states;
        revision: number;
        total: number | null;
    }[];
    page: number;
    last: number;
};
export type Lesson = {
    date: string;
    time: string;
    minutes: number;
    allocation?: string | null;
};
export type Hours = { from: string; to: string };
export type Pattern = Hours & {
    kind: 'single' | 'repeat';
    days: number[];
    times: (Hours & { day: number })[];
    exclude: string[];
    split: boolean;
};
type Basis = {
    currency: 'ETB';
    unit: Unit;
    amount: string;
    per_person: boolean;
    grouping: 'together' | 'separate';
    start: string;
    end: string;
};
export type Terms = Basis & {
    frequency: number;
    lessons: Lesson[];
    pattern?: Pattern;
};
export type Proposal = Basis &
    ({ pattern: Pattern } | { frequency: number; lessons: Lesson[] });
type Fees = { total: number; commission: number | null; net: number | null };
type Commercial = {
    policy: Pick<Commission, 'rateBps' | 'rounding' | 'version'> | null;
    conditions: { version: number; terms: string } | null;
    destination: { version: number; masked: string } | null;
    missing: LabelKey[];
};
export type Quote = Commercial &
    Fees & {
        rate: number;
        allocations: number[];
        units: (Fees & { lessons: number[] })[];
    };
type Source = Parties & {
    title: string;
    kind: Kind;
    requestVersion: number;
    proposal: number;
    offerVersion: number;
    learners: {
        number: number;
        pairs: { subject: LabelKey; grade: LabelKey }[];
    }[];
    language: LabelKey;
    format: LabelKey;
    method: LabelKey;
    area: LabelKey | null;
    timezone: string;
    direct: boolean;
    start: string;
    days: number[];
    availability: Availability;
    time: string;
    schedule: string;
    unit: Unit;
    amount: string;
    per_person: boolean;
    sessions: number;
    minutes: number;
    frequency: number;
    rosterVersion: number | null;
};
export type Snapshot = Parties & {
    terms: Terms;
    quote: Quote;
    consent: { id: number; arrangements: Arrangement[] | null } | null;
};
export type Revision = Snapshot & {
    revision: number;
    edition: number;
    replaces: number | null;
    author: Side;
    created: string;
    status:
        | 'awaiting'
        | 'changes'
        | 'declined'
        | 'superseded'
        | 'accepted'
        | 'replaced';
    customerAt: string | null;
    tutorAt: string | null;
    review: boolean;
};
export type Desk = {
    source: Source;
    side: Side;
    revision: number;
    active: number;
    consent: Consent | null;
    consentVersion: number;
    voluntary: boolean;
    commercial: Commercial;
    draft: Terms | null;
    history: Revision[];
};
export type Change =
    | { operation: 'accept'; confirmed: true }
    | { operation: 'decline' | 'changes' }
    | {
          operation: 'share';
          arrangements: Arrangement[];
          confirmed: true;
          consent: number;
      }
    | { operation: 'revoke'; consent: number }
    | (Proposal & { operation: 'draft'; consent: number })
    | (Proposal & {
          operation: 'submit';
          active: number;
          consent: number;
          policy: number;
          conditions: number;
          destination: number;
      });
export type Controls = {
    desk: Desk;
    publicId: string;
    busy: boolean;
    save: (change: Change) => void;
};
