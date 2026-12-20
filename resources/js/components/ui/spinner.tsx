import { useLanguage } from "@/hooks/use-language"
import { Loader2Icon } from "lucide-react"

import { cn } from "@/lib/utils"

function Spinner({ className, ...props }: React.ComponentProps<"svg">) {
  const { t } = useLanguage()
  return (
    <Loader2Icon
      role="status"
      aria-label={t('loading')}
      className={cn("size-4 animate-spin", className)}
      {...props}
    />
  )
}

export { Spinner }
