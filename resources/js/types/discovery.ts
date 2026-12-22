import type { Site } from '@/components/site/site';
import type { PublicTutor } from '@/types/profiles';
import type { LabelKey } from '@/types/workspace';

export type TutorSummary = Omit<
    PublicTutor,
    'biography' | 'timezone' | 'version' | 'publicId' | 'unit'
> & {
    publicId: string;
    unit: 'hour' | 'session' | 'week' | 'month';
    distance: number | null;
    place: LabelKey | null;
    saved: boolean;
};
export type SearchFilters = {
    q?: string;
    subject?: string;
    grade?: string;
    language?: string;
    method?: string;
    format?: string;
    unit?: string;
    min?: string;
    max?: string;
    day?: number;
    date?: string;
    start?: string;
    end?: string;
    support?: string[];
    volunteer?: boolean;
    area?: string;
    radius?: number;
    sort?: string;
    page?: number;
    lat?: number;
    lng?: number;
};
export type SearchResults = {
    tutors: TutorSummary[];
    total: number;
    page: number;
    last: number;
};
export type DiscoveryProps = {
    site: Site;
    results: SearchResults;
    filters: SearchFilters;
    choices: Record<string, LabelKey[]>;
    places: LabelKey[];
    error?: LabelKey | null;
};
