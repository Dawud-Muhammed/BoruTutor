import type { LabelKey, Page, Ref } from '@/types/workspace';

export type Relationship = {
    id: number;
    incoming: boolean;
    name: string | null;
    suffix: string | null;
    status:
        | 'pending'
        | 'accepted'
        | 'declined'
        | 'cancelled'
        | 'revoked'
        | 'expired';
    expires: string | null;
    operations: ('accept' | 'decline' | 'revoke' | 'cancel')[];
};

export type Plan = {
    link: number;
    grade: LabelKey | '';
    subjects: LabelKey[];
};

export type Roster = {
    roster: number | null;
    version: number;
    learners: Plan[];
    payer: number | null;
    customer: number | null;
    format: LabelKey | '';
    language: LabelKey | '';
};

export type FamilyProps = {
    links: Page<Relationship>;
    learners: Page<Ref>;
    selected: number | null;
    drafts: Page<{
        id: number;
        version: number;
        format: LabelKey;
        language: LabelKey;
    }>;
    choices: Record<'subject' | 'grade' | 'format' | 'language', LabelKey[]>;
    roster: Roster | null;
};

export type EditorProps = Pick<
    FamilyProps,
    'learners' | 'roster' | 'choices' | 'selected'
>;
