CREATE TABLE llx_hrpointage_history (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 entity integer NOT NULL,
 fk_employee integer NOT NULL,
 fk_user_author integer NOT NULL,
 date_creation datetime NOT NULL,
 action varchar(32) NOT NULL,
 detail text NOT NULL
) ENGINE=innodb;
