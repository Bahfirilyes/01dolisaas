-- Upgrade: hourly overtime rate per employee (ignored when the column already exists).
ALTER TABLE llx_hrpointage_rate ADD COLUMN overtime_rate decimal(24,8) NULL;
