export const kinds = {
    invitation: 'msgInvitation',
    proposal: 'msgProposal',
    individual: 'msgBooking',
    family: 'msgFamily',
    group: 'msgGroup',
    booking: 'msgBooking',
} as const;
export type Source = {
    kind: 'invitation' | 'proposal' | 'booking';
    context: string;
};
export type Context = Source & {
    title: string;
    name: string | null;
    link: string | null;
};
export type Thread = {
    publicId: string;
    group: string | null;
    title: string;
    kind: keyof typeof kinds;
    name: string | null;
    context: string | null;
    lastAt: string | null;
    unread: number;
    canSend: boolean;
};
export type Listing<T> = { items: T[]; page: number; last: number };
export type Attachment = { id: string; type: 'image/jpeg'; size: number };
export type Message = {
    id: string;
    sender: string;
    mine: boolean;
    body: string | null;
    time: string;
    attachments: Attachment[];
};
export type History = {
    thread: Thread;
    items: Message[];
    older: boolean;
    newer: boolean;
    readThrough: string | null;
};
