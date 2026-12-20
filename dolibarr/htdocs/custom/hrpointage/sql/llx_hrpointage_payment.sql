CREATE TABLE llx_hrpointage_payment (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_employee integer NOT NULL,
 period_start date NOT NULL,
 period_end date NOT NULL,
 amount decimal(24,8) NOT NULL,
 currency_code varchar(3) NOT NULL,
 deduct_late integer NOT NULL DEFAULT 0,
 fk_account integer NOT NULL,
 fk_salary integer NOT NULL,
 fk_payment integer NOT NULL,
 date_payment date NOT NULL,
 fk_user_author integer NOT NULL,
 date_creation datetime NOT NULL,
 INDEX idx_hrpointage_payment_employee (entity, fk_employee)
) ENGINE=innodb;
