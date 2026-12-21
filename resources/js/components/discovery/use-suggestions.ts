import { useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import type { LabelKey } from '@/types/workspace';

export function useSuggestions(
    options: LabelKey[],
    select: (subject: LabelKey) => void,
    prefix: string,
) {
    const field = useRef<HTMLInputElement>(null);
    const [open, expand] = useState(false);
    const [index, highlight] = useState(-1);
    const active = open ? options[index] : undefined;
    function close() {
        expand(false);
        highlight(-1);
    }
    function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        if (event.nativeEvent.isComposing) return;
        switch (event.key) {
            case 'Escape':
                close();
                break;
            case 'Enter':
                if (active) {
                    event.preventDefault();
                    select(active);
                }
                close();
                break;
            case 'ArrowDown':
            case 'ArrowUp': {
                event.preventDefault();
                expand(true);
                const next =
                    event.key === 'ArrowDown'
                        ? Math.min(index + 1, options.length - 1)
                        : index < 1
                          ? options.length - 1
                          : index - 1;
                highlight(next);
                const option = options[next];
                if (option)
                    requestAnimationFrame(() =>
                        document
                            .getElementById(prefix + option)
                            ?.scrollIntoView({ block: 'nearest' }),
                    );
                break;
            }
        }
    }
    return {
        open,
        active,
        close,
        field,
        input: {
            ref: field,
            'aria-expanded': open && options.length > 0,
            'aria-activedescendant': active ? prefix + active : undefined,
            onClick() {
                field.current?.select();
                expand(true);
            },
            onInput() {
                expand(true);
                highlight(-1);
            },
            onBlur: close,
            onKeyDown,
        },
    };
}
