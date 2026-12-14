import type { RouteObject } from 'react-router-dom';
import { page } from '../shared';

/** Zones: who works where, figures per zone and person, states, history and settings. */
export const routes: RouteObject[] = [page('zones', 'zones', () => import('./ZonesPage'))];
