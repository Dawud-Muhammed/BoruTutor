import { useState } from 'react';

export function useClipboard() {
    const [copied, setCopied] = useState(false);
    const copy = async (text: string): Promise<boolean> => {
        try {
            await navigator.clipboard.writeText(text);
            setCopied(true);
            return true;
        } catch {
            setCopied(false);
            return false;
        }
    };
    return [copied, copy] as const;
}
