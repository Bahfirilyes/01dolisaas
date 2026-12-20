CREATE TABLE llx_hrpointage_deduction (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_shift integer NOT NULL,
 amount decimal(24,8) NOT NULL,
 UNIQUE KEY uk_hrpointage_deduction_shift (entity, fk_shift)
) ENGINE=innodb;
