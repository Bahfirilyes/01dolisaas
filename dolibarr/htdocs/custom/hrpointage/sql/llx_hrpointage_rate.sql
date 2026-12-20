CREATE TABLE llx_hrpointage_rate (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_employee integer NOT NULL,
 daily_rate decimal(24,8) NOT NULL DEFAULT 0,
 overtime_rate decimal(24,8) NULL,
 UNIQUE KEY uk_hrpointage_rate_employee (entity, fk_employee)
) ENGINE=innodb;
