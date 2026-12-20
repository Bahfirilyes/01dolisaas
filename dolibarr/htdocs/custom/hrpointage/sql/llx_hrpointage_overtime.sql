-- Copyright (C) 2026 MisterGosto
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.

-- Overtime hours entered manually per employee and day, valued at the employee overtime rate.
CREATE TABLE llx_hrpointage_overtime (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_employee integer NOT NULL,
 work_date date NOT NULL,
 minutes integer NOT NULL,
 hourly_rate decimal(24,8) NOT NULL,
 amount decimal(24,8) NOT NULL,
 note text,
 canceled integer NOT NULL DEFAULT 0,
 fk_payment integer NOT NULL DEFAULT 0,
 paid_amount decimal(24,8) NOT NULL DEFAULT 0,
 submission_key varchar(64) NOT NULL,
 fk_user_author integer NOT NULL,
 date_creation datetime NOT NULL,
 UNIQUE KEY uk_hrpointage_overtime_submission (entity, submission_key),
 INDEX idx_hrpointage_overtime_employee (entity, fk_employee, work_date)
) ENGINE=innodb;
