import type { RouteObject } from 'react-router-dom';
import { page } from '../../shared';

/** Extra routes owned by the hostel unit (paths relative to /admin). */
export const routes: RouteObject[] = [
  page('hostel/interests', 'hostel', () => import('../HostelInterestsPage')),
  page('hostel/gate-passes', 'hostel', () => import('../HostelGatePassesPage')),
  page('hostel/mess', 'hostel', () => import('../HostelMessPage')),
  page('hostel/roll-call', 'hostel', () => import('../HostelRollCallPage')),
];
