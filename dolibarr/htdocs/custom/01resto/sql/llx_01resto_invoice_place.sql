-- 01Resto: TakePOS table (place) of each validated sale, printed on the receipt. place 0 = takeaway.
CREATE TABLE llx_01resto_invoice_place (
 fk_facture integer NOT NULL PRIMARY KEY,
 entity integer NOT NULL DEFAULT 1,
 place integer NOT NULL DEFAULT 0
) ENGINE=innodb;
