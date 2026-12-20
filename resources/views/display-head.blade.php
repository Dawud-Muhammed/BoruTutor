<script>
    (() => {
        const root = document.documentElement;
        const display = @js($preferences ?? \App\Data\DisplayPreferences::DEFAULTS);
        @if(isset($status))
        if (display.appearance === 'system') {
            matchMedia('(prefers-color-scheme: dark)').addEventListener('change', ({matches}) => {
                root.classList.toggle('dark', matches);
                root.style.colorScheme = matches ? 'dark' : 'light';
            });
        }
        @endif
        const dark = display.appearance === 'dark' || (display.appearance === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        root.classList.toggle('dark', dark);
        root.style.colorScheme = dark ? 'dark' : 'light';
        root.style.fontSize = display.textSize + '%';
        for (const [name, value] of Object.entries(display)) root.dataset[name] = String(value);
    })();
</script>
<style>
    html { --background:#fff; --foreground:#12213b; --link:#1455ff; --warning:#b83e1b; background:var(--background); color:var(--foreground); }
    html.dark { --background:#101827; --foreground:#f6f8fc; --link:#94b6ff; --warning:#ffa68c; }
    html[data-contrast=true] { --foreground:#000; --link:#002891; }
    html.dark[data-contrast=true] { --background:#000; --foreground:#fff; --link:#cce5ff; }
</style>
