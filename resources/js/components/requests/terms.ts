import type { Unit } from '@/components/profiles/lessons';
import type { DayWindow } from './availability';
import type { Calendar } from '@/lib/calendar';
import { localDate } from '@/lib/translations';
import type { LabelKey } from '@/types/workspace';

export const stages = ['rqWho', 'rqNeed', 'rqSchedule', 'rqReview'] as const;
export const kinds = {
    self: 'rqSelf',
    linked: 'familySelect',
    family: 'familyRoster',
    group: 'sgTitle',
} as const;
export const states = {
    draft: 'prDraft',
    open: 'rqOpen',
    closed: 'rqClosed',
    withdrawn: 'rqWithdrawn',
    hired: 'rqHired',
} as const;
export const labels = {
    source: 'workLearners',
    kind: 'rqWho',
    subject: 'sgSubject',
    grade: 'familyGrade',
    title: 'rqHeading',
    brief: 'rqBrief',
    objective: 'rqObjective',
    language: 'workLanguage',
    format: 'workType',
    area: 'sgArea',
    method: 'prMethods',
    support: 'findSupport',
    private_support: 'rqNote',
    amount: 'workBudget',
    per_person: 'workEach',
    unit: 'workBasis',
    start_date: 'workStart',
    days: 'rqOption',
    availability: 'rqSeparate',
    start: 'prStart',
    end: 'prEnd',
    duration: 'rqDuration',
    frequency: 'workFrequency',
    sessions: 'workSessions',
    calendar: 'calendarPreference',
} as const;

export type Kind = keyof typeof kinds;
export type Status = keyof typeof states;
export type Target = { id: string; name: string } | null;
export type Option = {
    id: number | null;
    kind: Kind;
    version: number | null;
    name: string;
    count: number;
    payer: string;
    customer: string;
    creator?: string;
    language?: LabelKey;
    format?: LabelKey;
    pairs: { name: string; subject: LabelKey; grade: LabelKey }[];
};
export type Terms = {
    kind: Kind;
    source: number | null;
    source_version: number | null;
    target: string | null;
    subject: LabelKey | null;
    grade: LabelKey | null;
    title: string | null;
    brief: string | null;
    objective: string | null;
    language: LabelKey;
    format: LabelKey;
    method: LabelKey;
    area: LabelKey | null;
    support: LabelKey[];
    private_support: string | null;
    unit: Unit;
    amount: string | null;
    per_person: boolean;
    start_date: string;
    days: number[];
    availability?: { flexible: boolean; times: DayWindow[] };
    start: string;
    end: string;
    frequency: number;
    duration: number;
    sessions: number;
    calendar: Calendar;
};
export type Revision = Pick<
    Terms,
    | 'amount'
    | 'title'
    | 'unit'
    | 'duration'
    | 'frequency'
    | 'sessions'
    | 'format'
> & { revision: number; startDate: string };
export type Saved = { id: string; version: number; status: Status };
export type EditorProps = {
    options: Option[];
    target: Target;
    defaults?: Pick<
        Terms,
        'subject' | 'grade' | 'language' | 'method' | 'format' | 'area'
    > | null;
    choices: Record<string, LabelKey[]>;
    places: LabelKey[];
    history: Revision[];
    record:
        | (Saved & {
              revision: number;
              private: boolean;
              canEdit: boolean;
              endedProposal: 'withdrawn' | 'declined' | null;
              data: Terms;
          })
        | null;
};
export type Fields = { data: Terms; patch: (updates: Partial<Terms>) => void };

export function initial(
    { record, target, choices, defaults, places }: EditorProps,
    calendar: Calendar,
): Terms {
    if (record) return record.data;
    const selected = (group: string, code: LabelKey) =>
        choices[group].includes(code) ? code : choices[group][0];
    const format = selected('format', 'formatOnline');
    return {
        kind: 'self',
        source: null,
        source_version: null,
        target: target?.id ?? null,
        subject: selected('subject', 'subjectMath'),
        grade: selected('grade', 'gradeTen'),
        title: null,
        brief: null,
        objective: null,
        language: selected('teaching_language', 'teachAmharic'),
        method: selected('method', 'methodPractice'),
        format,
        area: format === 'formatInPerson' ? places[0] : null,
        support: [],
        private_support: null,
        amount: null,
        unit: 'hour',
        per_person: false,
        days: [1],
        start: '16:00',
        end: '18:00',
        duration: 60,
        frequency: 1,
        sessions: 1,
        calendar,
        start_date: localDate(new Date(Date.now() + 7 * 86_400_000))!.iso,
        ...defaults,
    };
}

export function santim(value: string | null) {
    if (!value || !/^(0|[1-9]\d{0,12})(\.\d{1,2})?$/.test(value)) return 0;
    const [whole, fraction = ''] = value.split('.');
    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
}

export type Issues = Partial<Record<keyof typeof labels | 'form', LabelKey>>;
export function relatedStep(field: string) {
    if (['kind', 'source', 'subject', 'grade'].includes(field)) return 0;
    if (
        [
            'title',
            'brief',
            'objective',
            'format',
            'area',
            'language',
            'method',
            'support',
            'private_support',
        ].includes(field)
    )
        return 1;
    return field === 'form' ? null : 2;
}

export function check(
    data: Terms,
    count: number,
    step: number,
    maxMinutes: number,
    draft = false,
) {
    const issues: Issues = {};
    if (data.kind !== 'self' && !data.source) issues.source = 'rqInvalid';
    if (!step) return issues;
    if (!draft)
        for (const field of ['title', 'brief', 'objective'] as const) {
            if (!data[field]?.trim()) issues[field] = 'rqInvalid';
        }
    if (step === 1) return issues;
    if (
        (!draft || data.amount) &&
        (!santim(data.amount) ||
            !Number.isSafeInteger(
                santim(data.amount) * (data.per_person ? count : 1),
            ))
    )
        issues.amount = 'rqInvalid';
    if (!data.start_date || data.start_date < localDate(new Date())!.iso)
        issues.start_date = 'rqInvalid';

    const minutes = (time: string) =>
        Number(time.slice(0, 2)) * 60 + Number(time.slice(3));
    if (!data.days.length) issues.days = 'rqInvalid';
    if (
        !Number.isInteger(data.duration) ||
        data.duration < 1 ||
        data.duration > maxMinutes
    )
        issues.duration = 'rqInvalid';
    if (data.availability) {
        if (
            data.availability.times.some(
                ({ start, end }) =>
                    !start ||
                    !end ||
                    minutes(start) + data.duration > minutes(end),
            )
        )
            issues.availability = 'rqInterval';
    } else {
        if (!data.start) issues.start = 'rqInvalid';
        if (!data.end) issues.end = 'rqInvalid';
        else if (minutes(data.start) + data.duration > minutes(data.end))
            issues.end = 'rqInterval';
    }
    if (
        !Number.isInteger(data.frequency) ||
        data.frequency < 1 ||
        data.frequency > data.days.length
    )
        issues.frequency = 'rqCoverage';
    if (
        !Number.isInteger(data.sessions) ||
        data.sessions > 32767 ||
        data.sessions < data.frequency ||
        (data.unit === 'session' && data.sessions !== 1) ||
        (data.unit === 'week' && data.sessions !== data.frequency) ||
        (data.unit === 'month' && data.sessions > 5 * data.frequency)
    )
        issues.sessions = 'rqCoverage';
    return issues;
}
