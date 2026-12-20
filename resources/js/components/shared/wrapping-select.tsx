import { ChevronDown } from 'lucide-react';
import type { ComponentProps } from 'react';

type Props = Pick<
    ComponentProps<'select'>,
    'id' | 'name' | 'value' | 'onChange' | 'children'
> & {
    label: string;
};

// A native select clips long choices to one line. Keep its picker and keyboard
// behavior while allowing the visible value to wrap at larger text sizes.
export default function WrappingSelect({ label, ...props }: Props) {
    return (
        <span className="workspace-input relative flex w-auto items-center justify-between gap-2 focus-within:outline-3 focus-within:outline-offset-3 focus-within:outline-link">
            <span className="min-w-0 wrap-anywhere" aria-hidden="true">
                {label}
            </span>
            <ChevronDown className="size-4 shrink-0" aria-hidden />
            <select
                {...props}
                className="absolute inset-0 size-full min-w-0 cursor-pointer opacity-0"
            />
        </span>
    );
}
