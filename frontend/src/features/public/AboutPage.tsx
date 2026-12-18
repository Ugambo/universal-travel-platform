import { useAgencySite } from '../site/SiteProvider'
import { EmptyState } from '../../components/ui'
import { PageHero } from './ServicesPage'

/** Shows only content the agency has written; nothing is invented. */
export default function AboutPage() {
  const { agency, settings } = useAgencySite()
  return (
    <>
      <PageHero title={`About ${agency.name}`} />
      <div className="mx-auto max-w-3xl px-4 py-16 sm:px-6">
        {settings.website.about_summary
          ? <p className="whitespace-pre-line text-lg leading-relaxed text-slate-700">{settings.website.about_summary}</p>
          : <EmptyState title="Company profile coming soon" description="This agency has not published its company profile yet." />}
      </div>
    </>
  )
}
