import { CircleCheck, CircleMinus } from 'lucide-react'
import { cn } from '@/lib/utils'

interface StatusIndicatorProps {
  active: boolean
  activeLabel?: string
  inactiveLabel?: string
  className?: string
}

// ui-ux-rules.md Rule 16.1: status shown as colored icon instead of text badge
export function StatusIndicator({
  active,
  activeLabel = 'Hoạt động',
  inactiveLabel = 'Ngừng hoạt động',
  className,
}: StatusIndicatorProps) {
  const label = active ? activeLabel : inactiveLabel
  const Icon = active ? CircleCheck : CircleMinus

  return (
    <span
      className={cn('inline-flex items-center', active ? 'text-success' : 'text-neutral', className)}
      title={label}
    >
      <Icon className="size-4.5" />
      <span className="sr-only">{label}</span>
    </span>
  )
}
