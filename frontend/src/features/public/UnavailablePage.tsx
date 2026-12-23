import { Link } from 'react-router'
import { FullPageMessage } from '../../components/ui'
import { useSite } from '../site/SiteProvider'
import { useT } from '../../i18n/core'

export default function UnavailablePage() {
  const t = useT()
  const site = useSite()
  const name = site.kind === 'agency_unavailable' ? site.agency.name : ''
  return (
    <FullPageMessage title={name}>
      <p>{t('This website is not available at the moment. Please check back later.')}</p>
      <p className="mt-6 text-sm"><Link to="/login?portal=staff" className="text-slate-500 underline">{t('Staff sign-in')}</Link></p>
    </FullPageMessage>
  )
}
