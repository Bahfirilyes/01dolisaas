CREATE TABLE llx_hrpointage_shift (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_employee integer NOT NULL,
 work_date date NOT NULL,
 start_minute integer NOT NULL,
 end_minute integer NOT NULL,
 break_minutes integer NOT NULL DEFAULT 0,
 attendance varchar(16) NOT NULL DEFAULT 'planned',
 late_minutes integer NOT NULL DEFAULT 0,
 daily_rate decimal(24,8) NOT NULL DEFAULT 0,
 note text,
 revision integer NOT NULL DEFAULT 1,
 fk_user_modif integer NOT NULL,
 tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uk_hrpointage_employee_date (entity, fk_employee, work_date)
) ENGINE=innodb;
