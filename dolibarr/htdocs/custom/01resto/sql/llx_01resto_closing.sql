-- End-of-service physical counts; validated sheets are immutable.
CREATE TABLE llx_01resto_closing (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_warehouse integer NOT NULL,
 service_date date NOT NULL,
 service_slot varchar(16) NOT NULL,
 status integer NOT NULL DEFAULT 0,
 revision integer NOT NULL DEFAULT 0,
 note varchar(500),
 count_mode varchar(16) NOT NULL DEFAULT 'remaining',
 fk_user_author integer NOT NULL,
 fk_user_validator integer,
 date_creation datetime NOT NULL,
 date_validation datetime,
 UNIQUE KEY uk_01resto_closing_slot (entity,fk_warehouse,service_date,service_slot)
) ENGINE=innodb;
