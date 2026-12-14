/** Shared API types. */

export interface AppInfo {
  name: string;
  version: string;
  institute_name: string;
  short_name: string;
  tagline: string;
  logo: string;
  logo_white: string;
  logo_icon: string;
  currency_symbol: string;
  date_format: string;
  base_path: string;
  site_url: string;
  session_timeout: number;
  password_policy: { min_length: number; uppercase: boolean; number: boolean; special: boolean };
}

export interface SessionUser {
  id: number;
  name: string;
  username: string;
  email: string;
  phone: string | null;
  avatar: string | null;
  designation: string | null;
  roles: string | null;
  theme: 'light' | 'dark' | 'system';
  faculty_id: number | null;
  last_login_at: string | null;
  last_login_ip: string | null;
  must_change_password: boolean;
  /** Why the mandatory "Set a new password" screen is shown (null when no change is pending). */
  password_change_reason?: 'expired' | 'required' | null;
}

export interface AcademicSession {
  id: number;
  name: string;
  is_current: boolean;
  status: string;
}

export interface SessionPayload {
  authenticated: boolean;
  csrf_token: string;
  app: AppInfo;
  user?: SessionUser;
  is_super?: boolean;
  permissions?: Record<string, string[]>;
  sessions?: AcademicSession[];
  current_session_id?: number | null;
  zone?: ZoneSession;
}

/** A zone as shown in lists, filters and badges. */
export interface ZoneRef {
  id: number;
  key: string;
  name: string;
  color: string;
}

/**
 * Whose records this login works with (app/zones.php): all = Head Office, zone = every record of `zones`, own = only the
 * records given to this person. `zones` = the zones of the login, for Head Office every active zone. `view` = the one zone
 * Head Office looks at now (null = all).
 */
export interface ZoneSession {
  level: 'all' | 'zone' | 'own';
  label: string;
  zones: ZoneRef[];
  view: number | null;
}

export interface Paginated<T> {
  rows: T[];
  total: number;
  page: number;
  per_page: number;
  pages: number;
  from?: number;
  to?: number;
  summary?: Record<string, unknown> | null;
}

export interface Option {
  value: string | number;
  label: string;
  sub?: string;
  color?: string;
}

export type Row = Record<string, any>; // eslint-disable-line @typescript-eslint/no-explicit-any
