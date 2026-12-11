-- Allow 'login' purpose in auth_otps for passwordless email-code sign-in.
-- Run in the Supabase SQL Editor if you already ran 2026_12_01_normalize_3nf_supabase.sql.

ALTER TABLE public.auth_otps
    DROP CONSTRAINT IF EXISTS auth_otps_purpose_check;

ALTER TABLE public.auth_otps
    ADD CONSTRAINT auth_otps_purpose_check
    CHECK (purpose IN ('register', 'password_reset', 'login'));
