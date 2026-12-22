import type { Source as MessageSource } from '@/components/messages/types';
import type { Availability } from '@/components/requests/availability';
import type { Unit } from '@/components/profiles/lessons';
import type { TutorSummary } from '@/types/discovery';
import type { LabelKey } from '@/types/workspace';

export type Need = {
    revision: number;
    kind: 'linked' | 'self' | 'family' | 'group';
    title: string;
    brief: string;
    objective: string;
    learner_count: number;
    pairs: { subject: LabelKey; grade: LabelKey }[];
    language: LabelKey;
    format: LabelKey;
    method: LabelKey;
    area: LabelKey | null;
    support: LabelKey[];
    days: number[];
    availability: Availability;
    hours: string;
    start_date: string;
    duration: number;
    frequency: number;
    sessions: number;
    unit: Unit;
    per_person: boolean;
    amount_santim: number;
    customer?: string;
    payer?: string;
};
export type Terms = {
    amount: string;
    unit: Unit;
    minutes: number;
    frequency: number;
    sessions: number;
    format: LabelKey;
    per_person: boolean;
    schedule: string;
    approach: string;
    message: string;
    support: LabelKey[];
    clarification: string | null;
};
export type Offer = {
    version: number;
    revision: number;
    terms: Terms;
    side: 'customer' | 'tutor';
    date: string;
    total: number;
    count: number;
};
export type Proposal = {
    messageContext?: MessageSource | null;
    id: number;
    status: 'active' | 'closed' | 'selected' | 'withdrawn' | 'declined';
    version: number;
    available: boolean;
    stale: boolean;
    profile: TutorSummary | null;
    current: Offer;
    history: Offer[];
    shortlisted?: boolean;
};
type Invitation = {
    messageContext?: MessageSource | null;
    id: number;
    name: string | null;
    note: string | null;
    date: string;
    revision: number;
    status:
        | 'pending'
        | 'accepted'
        | 'declined'
        | 'closed'
        | 'cancelled'
        | 'superseded';
};
export type Desk = {
    request: Need;
    customer: boolean;
    direct: boolean;
    selected: boolean;
    agreed: boolean;
    winner: { name: string | null; version: number } | null;
    status: 'open' | 'closed' | 'hired' | 'withdrawn';
    page: number;
    last: number;
    total: number;
    items: Proposal[];
    canInvite: boolean;
    canOffer: boolean;
    invitations: { items: Invitation[]; page: number; last: number };
    eligible: { id: string; name: string }[];
    profile: { unit: Unit; rate_santim: number; support: LabelKey[] } | null;
};
export type Filters = {
    sort?: 'oldest' | 'newest';
    shortlist?: boolean;
    page?: number;
    invitations?: number;
    tutor?: string;
    search?: string;
    compare?: number[];
};
export type Fault = { error: LabelKey; fields?: Record<string, LabelKey> };
