import type { LabelKey } from '@/types/workspace';

export type ProfileKind = 'basic' | 'tutor';
type Decision = 'approved' | 'rejected' | 'revoked' | 'invalidated';
export type ProfileStatus = Decision | 'pending' | 'draft';
export type Submission = {
    id: number;
    revision: number;
    kind: ProfileKind;
    status: Exclude<ProfileStatus, 'draft'>;
    display_name: string;
    submitted_at: string;
    decisions: {
        decision: Decision;
        feedback: string | null;
        notes?: string | null;
        decided_at: string;
    }[];
};

export type ProfileSummary = {
    exists: boolean;
    basic: ProfileStatus;
    tutor: ProfileStatus;
    eligible: boolean;
    published: boolean;
};

export type ProfileOptions = Record<
    | 'subject'
    | 'grade'
    | 'teaching_language'
    | 'method'
    | 'format'
    | 'area'
    | 'accommodation',
    LabelKey[]
>;

export type Qualification = {
    title: string;
    field: string;
    institution: string;
    completed_on: string;
};

export type BasicProfile = {
    display_name: string;
    introduction: string;
};

export type Teaching = {
    headline: string;
    biography: string;
    rate: string;
    unit: 'hour' | 'week' | 'month' | 'session' | '';
    timezone: string;
    experience: {
        title: string;
        description: string;
        starts_on: string;
        ends_on: string;
    }[];
    pairs: { subject: LabelKey; grade: LabelKey }[];
    availability: {
        day: number;
        start: string;
        end: string;
        format: LabelKey;
    }[];
    teaching_language: LabelKey[];
    method: LabelKey[];
    format: LabelKey[];
    area: LabelKey[];
    accommodation: LabelKey[];
};

export type Profile = BasicProfile &
    Teaching & {
        version: number;
        publicId: string | null;
        published: boolean;
        portrait_revision: number | null;
        qualifications: (Qualification & {
            id: number | null;
            evidence_uuid: string | null;
        })[];
    };

export type ProfileEditor = {
    profile: Profile;
    options: ProfileOptions;
    history: Submission[];
    eligible: boolean;
    basicApproved: boolean;
    missing: Record<ProfileKind, string[]>;
};

export type PublicTutor = Teaching & {
    version: number;
    publicId: string | null;
    display_name: string;
    portrait: string | null;
    verified: boolean;
    qualifications: Qualification[];
};

export type Snapshot = Pick<BasicProfile, 'display_name'> &
    Teaching & {
        qualifications: (Qualification & { evidence_uuid?: string | null })[];
    };
