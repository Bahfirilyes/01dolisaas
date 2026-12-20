-- 01Resto daily operating costs. Amounts are HT and independent of invoice purchases.
CREATE TABLE llx_01resto_day_costs (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL DEFAULT 1,
 day_date date NOT NULL,
 materials_cost double(24,8) DEFAULT NULL,
 other_costs double(24,8) DEFAULT NULL,
 currency varchar(3) NOT NULL,
 fk_user_author integer NOT NULL,
 fk_user_modif integer NOT NULL,
 date_creation datetime NOT NULL,
 tms timestamp DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uk_01resto_day_costs (entity, day_date)
) ENGINE=innodb;
