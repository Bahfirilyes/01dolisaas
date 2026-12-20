-- Upgrade 1.9: sheets record consumed quantities; older sheets keep the remaining-quantity mode.
ALTER TABLE llx_01resto_closing ADD COLUMN count_mode varchar(16) NOT NULL DEFAULT 'remaining';
