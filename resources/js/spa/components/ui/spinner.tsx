// app: copy through t() from lang/*/kit.php (React-only plan Z.2).
import { cn } from "@/lib/cn"
import { Loader2Icon } from "lucide-react"
import { t } from '@/lib/i18n/t';

function Spinner({ className, ...props }: React.ComponentProps<"svg">) {
  return (
    <Loader2Icon
      role="status"
      aria-label={t('kit.app.ui_spinner.loading')}
      className={cn("size-4 animate-spin", className)}
      {...props}
    />
  )
}

export { Spinner }
