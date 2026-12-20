CREATE TABLE llx_hrpointage_recovery (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_advance integer NOT NULL,
 fk_payment integer NOT NULL,
 amount decimal(24,8) NOT NULL,
 UNIQUE KEY uk_hrpointage_recovery_payment (entity, fk_advance, fk_payment)
) ENGINE=innodb;
