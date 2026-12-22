import type { Site } from '@/components/site/site';
import type { Availability } from '@/components/requests/availability';
import type { Unit } from '@/components/profiles/lessons';
import type { LabelKey } from '@/types/workspace';

export type RequestCard = {
    publicId: string;
    availability: Availability;
    title: string;
    brief: string;
    guardian: boolean;
    kind: 'individual' | 'family' | 'group';
    count: number;
    pairs: { subject: LabelKey; grade: LabelKey }[];
    format: LabelKey;
    area: LabelKey | null;
    total: string;
    each: string | null;
    unit: Unit;
    proposalCount: number;
    saved: boolean;
    applied: boolean;
    customer: boolean;
    creator: boolean;
};

export type WorkDetail = RequestCard & {
    version: number;
    objective: string;
    language: LabelKey;
    method: LabelKey;
    support: LabelKey[];
    days: number[];
    start: string;
    end: string;
    date: string;
    duration: number;
    sessions: number;
    frequency: number;
};

export type Group = 'posted' | 'unit' | 'kind' | 'format';
export type WorkFilters = Partial<Record<Group, string[]>> & {
    q?: string;
    subject?: string;
    grade?: string;
    area?: string;
    language?: string;
    sort?: string;
    page?: number;
};
export type WorkProps = {
    site: Site;
    results: {
        items: RequestCard[];
        total: number;
        page: number;
        last: number;
    };
    choices: Record<string, LabelKey[]>;
    places: LabelKey[];
    filters: WorkFilters;
    issue: LabelKey | null;
};
