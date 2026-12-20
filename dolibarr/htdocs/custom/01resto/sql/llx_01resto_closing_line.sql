CREATE TABLE llx_01resto_closing_line (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 fk_closing integer NOT NULL,
 fk_product integer NOT NULL,
 product_ref varchar(128) NOT NULL,
 product_label varchar(255) NOT NULL,
 fk_unit integer,
 unit_label varchar(16),
 expected_qty double(24,8) NOT NULL,
 counted_qty double(24,8) DEFAULT NULL,
 adjustment_qty double(24,8) DEFAULT NULL,
 fk_stock_movement integer DEFAULT NULL,
 UNIQUE KEY uk_01resto_closing_product (fk_closing,fk_product)
) ENGINE=innodb;
