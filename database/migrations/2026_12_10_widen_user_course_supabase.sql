-- Widen users.course so full PUP Biñan program names (e.g. BSBA-HRM, 92 chars) fit without truncation
ALTER TABLE public.users
    ALTER COLUMN course TYPE VARCHAR(150);
