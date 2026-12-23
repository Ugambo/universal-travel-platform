import { Link } from 'react-router'
import { useT } from '../../i18n'

export function NotFoundPage() {
  const t = useT()
  return (
    <div className="mx-auto flex max-w-xl flex-col items-center px-4 py-24 text-center">
      <p className="text-sm font-semibold text-brand-ink">404</p>
      <h1 className="mt-2 text-3xl font-bold text-slate-900">{t('Page not found')}</h1>
      <p className="mt-2 text-slate-600">{t('The page you are looking for does not exist.')}</p>
      <Link to="/" className="mt-6 font-medium text-brand-ink hover:underline">{t('Go home')}</Link>
    </div>
  )
}
