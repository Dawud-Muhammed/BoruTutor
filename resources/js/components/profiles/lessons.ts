import type { Teaching } from '@/types/profiles';
import type { LabelKey } from '@/types/workspace';

export const weekdays = [
    'prMonday',
    'prTuesday',
    'prWednesday',
    'prThursday',
    'prFriday',
    'prSaturday',
    'prSunday',
] as const;
export const units = {
    session: 'prSession',
    hour: 'prHourly',
    week: 'prWeekly',
    month: 'prMonthly',
} as const;
export type Unit = keyof typeof units;

export function gradesBySubject(pairs: Teaching['pairs']) {
    const grades = new Map<LabelKey, LabelKey[]>();
    for (const { subject, grade } of pairs) {
        const list = grades.get(subject) ?? [];
        list.push(grade);
        grades.set(subject, list);
    }
    return grades;
}
