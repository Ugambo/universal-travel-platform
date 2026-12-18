import { Briefcase, Building2, Car, Compass, GraduationCap, HeartHandshake, MapPinned, Palmtree, Plane, ShieldCheck, Stamp, Users, type LucideIcon } from 'lucide-react'

export const serviceIcons: Record<string, LucideIcon> = {
  flights: Plane,
  hotels: Building2,
  tour_packages: MapPinned,
  holiday_packages: Palmtree,
  visa_assistance: Stamp,
  travel_consultation: Compass,
  travel_insurance: ShieldCheck,
  airport_transfers: Car,
  group_travel: Users,
  corporate_travel: Briefcase,
  educational_travel: GraduationCap,
  pilgrimage_travel: HeartHandshake,
}

export function ServiceIcon({ k, className }: { k: string; className?: string }) {
  const Icon = serviceIcons[k] ?? Compass
  return <Icon className={className} aria-hidden />
}
