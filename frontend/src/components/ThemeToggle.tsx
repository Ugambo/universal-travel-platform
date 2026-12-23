import { Monitor, Moon, Sun } from 'lucide-react'
import { useT } from '../i18n/core'
import { useTheme } from '../lib/theme'
import { cx } from './ui'

/** One button that steps Light → Dark → System. The label always says the current setting and what a press does. */
export function ThemeToggle({ className }: { className?: string }) {
  const t = useT()
  const { preference, cycle } = useTheme()
  const Icon = preference === 'light' ? Sun : preference === 'dark' ? Moon : Monitor
  const now = preference === 'light' ? t('Light') : preference === 'dark' ? t('Dark') : t('Same as device')
  const label = `${t('Theme')}: ${now}. ${t('Change theme')}`
  return (
    <button type="button" onClick={cycle} aria-label={label} title={label}
      className={cx('rounded-lg p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900', className)}>
      <Icon className="size-5" aria-hidden />
    </button>
  )
}
