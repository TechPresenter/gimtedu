/** Shared types of the zone screens. API contract: header of api/routes/zones.php; rules: app/zones.php. */

/** Tables that carry a zone. */
export type ZoneTable = 'enquiries' | 'admissions' | 'students' | 'contact_messages' | 'hostel_interests' | 'wa_contacts';

/** A record to give or to move. `zone_id`: undefined = not known here, null = Head Office list. */
export interface ZoneTarget {
  id: number;
  name?: string;
  zone_id?: number | null;
  person_id?: number | null;
}

/** A person who can get a record (GET zones/assignees). */
export interface Assignee {
  id: number;
  name: string;
  designation: string | null;
  avatar: string | null;
  level: 'all' | 'zone' | 'own';
  zones: number[];
  zone_names: string;
}

export interface ZoneMove {
  id: number;
  from: string;
  to: string;
  from_user: string | null;
  to_user: string | null;
  reason: string | null;
  by: string;
  at: string;
}

const WORDS: Record<ZoneTable, [string, string]> = {
  enquiries: ['enquiry', 'enquiries'],
  admissions: ['application', 'applications'],
  students: ['student', 'students'],
  contact_messages: ['message', 'messages'],
  hostel_interests: ['registration', 'registrations'],
  wa_contacts: ['WhatsApp contact', 'WhatsApp contacts'],
};

/** "1 enquiry", "3 applications" */
export const countLabel = (table: ZoneTable, n: number) => `${n} ${WORDS[table][n === 1 ? 0 : 1]}`;
export const recordWord = (table: ZoneTable, n = 1) => WORDS[table][n === 1 ? 0 : 1];

/** Permission module of a table; the server checks the same one. */
export const TABLE_PERM: Record<ZoneTable, string> = {
  enquiries: 'enquiries', admissions: 'admissions', students: 'students', contact_messages: 'contact_messages', hostel_interests: 'hostel', wa_contacts: 'whatsapp_contacts',
};

/** Column that holds the person a record is given to (tables without one can only be moved, not given). */
export const PERSON_COLUMN: Partial<Record<ZoneTable, string>> = { enquiries: 'assigned_to', admissions: 'assigned_to', students: 'counsellor_id', wa_contacts: 'counsellor_id' };

export const LEVEL_LABEL: Record<Assignee['level'], string> = { own: 'Counsellor', zone: 'Zonal Head', all: 'Head Office' };
