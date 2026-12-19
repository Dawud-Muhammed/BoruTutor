export default function Heading({
    title,
    description,
}: {
    title: string;
    description?: string;
}) {
    return (
        <header>
            <h2 className="text-xl font-semibold tracking-tight">{title}</h2>
            {description && (
                <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                    {description}
                </p>
            )}
        </header>
    );
}
