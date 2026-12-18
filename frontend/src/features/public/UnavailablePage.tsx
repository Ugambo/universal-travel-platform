import { Link } from 'react-router'
import { FullPageMessage } from '../../components/ui'
import { useSite } from '../site/SiteProvider'

export default function UnavailablePage() {
  const site = useSite()
  const name = site.kind === 'agency_unavailable' ? site.agency.name : ''
  return (
    <FullPageMessage title={name}>
      <p>This website is not available at the moment. Please check back later.</p>
      <p className="mt-6 text-sm"><Link to="/login?portal=staff" className="text-slate-500 underline">Staff sign-in</Link></p>
    </FullPageMessage>
  )
}
