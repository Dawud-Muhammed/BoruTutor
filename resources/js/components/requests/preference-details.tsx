import { useState } from 'react';
import type { ReactNode } from 'react';

// Clearing a field or typing the first digit of a count must not collapse the
// disclosure or move the keyboard focus. Only initial values and errors open it.
export default function PreferenceDetails({
    initial,
    invalid = false,
    children,
}: {
    initial: boolean;
    invalid?: boolean;
    children: ReactNode;
}) {
    const [expanded, setExpanded] = useState(initial);
    return (
        <details
            className="min-w-0"
            open={expanded || invalid}
            onToggle={(event) => setExpanded(event.currentTarget.open)}
        >
            {children}
        </details>
    );
}
