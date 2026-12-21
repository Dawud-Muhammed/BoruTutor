import { ChevronDown } from 'lucide-react';
import { topics } from './site';
import type { Site } from './site';

export default function Questions({
    site,
    brief = false,
}: {
    site: Site;
    brief?: boolean;
}) {
    const list = brief
        ? (['Account', 'Availability', 'Access'] as const)
        : topics;
    return (
        <div className="divide-y border-y" lang={site.locale}>
            {list.map((key) => (
                <details key={key} className="group">
                    <summary className="flex cursor-pointer list-none items-center justify-between gap-4 py-5 font-semibold">
                        {site.fields[`faq${key}Q`]}
                        <ChevronDown
                            className="size-5 shrink-0 text-link group-open:rotate-180"
                            aria-hidden
                        />
                    </summary>
                    <p className="pb-6 leading-relaxed text-muted-foreground">
                        {site.fields[`faq${key}A`]}
                    </p>
                </details>
            ))}
        </div>
    );
}
