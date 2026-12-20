CREATE TABLE llx_hrpointage_paidday (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_employee integer NOT NULL,
 work_date date NOT NULL,
 fk_shift integer NOT NULL,
 fk_payment integer NOT NULL,
 amount decimal(24,8) NOT NULL,
 UNIQUE KEY uk_hrpointage_paidday_date (entity, fk_employee, work_date),
 UNIQUE KEY uk_hrpointage_paidday_shift (entity, fk_shift)
) ENGINE=innodb;
