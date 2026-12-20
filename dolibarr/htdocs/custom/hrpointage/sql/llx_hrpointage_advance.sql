CREATE TABLE llx_hrpointage_advance (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_employee integer NOT NULL,
 advance_date date NOT NULL,
 amount decimal(24,8) NOT NULL,
 note text,
 canceled integer NOT NULL DEFAULT 0,
 submission_key varchar(64) NOT NULL,
 fk_user_author integer NOT NULL,
 date_creation datetime NOT NULL,
 UNIQUE KEY uk_hrpointage_advance_submission (entity, submission_key),
 INDEX idx_hrpointage_advance_employee (entity, fk_employee, advance_date)
) ENGINE=innodb;
