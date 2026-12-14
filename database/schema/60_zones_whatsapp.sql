-- Zone of a WhatsApp contact (see 59_zones.sql). Needs the WhatsApp tables of 48_whatsapp.sql.
ALTER TABLE wa_contacts ADD COLUMN zone_id INT UNSIGNED NULL AFTER state, ADD KEY idx_wa_contacts_zone (zone_id);
