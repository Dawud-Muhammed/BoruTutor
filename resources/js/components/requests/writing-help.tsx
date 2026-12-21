import Writing from '@/components/profiles/writing';

type Props = {
    kind: 'request' | 'proposal';
    value: string;
    apply: (value: string) => void;
};

export default function WritingHelp({ kind, value, apply }: Props) {
    return (
        <Writing
            field={kind}
            value={value}
            onApply={apply}
            maxLength={kind === 'request' ? 600 : 500}
        />
    );
}
