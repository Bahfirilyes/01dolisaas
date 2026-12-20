<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * Table (place) of a TakePOS sale.
 * TakePOS keeps the table only in the draft ref "(PROV-POS<terminal>-<place>)" and loses it at validation,
 * so the place is saved at BILL_VALIDATE in llx_01resto_invoice_place to be printed on the receipt.
 * Place 0 (and counter sales "0-1", "0-2"...) means takeaway.
 */
final class ZeroOneRestoPlace
{
	/**
	 * @param string $ref Invoice ref, e.g. "(PROV-POS1-5)" or "(PROV-POS1-0-2)".
	 * @return int|null Table id (0 = takeaway), null when the ref is not a TakePOS draft ref.
	 */
	public static function parse(string $ref): ?int
	{
		if (!preg_match('/^\(PROV-POS[^-()]+-(\d+)(-\d+)?\)$/', $ref, $m)) {
			return null;
		}
		return (int) $m[1];
	}

	/**
	 * Save the place of an invoice being validated (call from BILL_VALIDATE).
	 * @param DoliDB $db Database handler.
	 * @param Facture $invoice Invoice; uses oldref (draft ref) set by Facture::validate().
	 * @return int 1 saved, 0 not a TakePOS draft, -1 error.
	 */
	public static function saveFromDraft($db, $invoice): int
	{
		$place = self::parse((string) (!empty($invoice->oldref) ? $invoice->oldref : $invoice->ref));
		if ($place === null || (int) $invoice->id <= 0) {
			return 0;
		}
		$sql = 'REPLACE INTO '.MAIN_DB_PREFIX.'01resto_invoice_place (fk_facture, entity, place)';
		$sql .= ' VALUES ('.((int) $invoice->id).', '.((int) $invoice->entity ?: 1).', '.((int) $place).')';
		if ($db->query($sql)) {
			return 1;
		}
		// Table missing (module not re-activated yet): create it once and retry.
		$db->query('CREATE TABLE IF NOT EXISTS '.MAIN_DB_PREFIX.'01resto_invoice_place (fk_facture integer NOT NULL PRIMARY KEY, entity integer NOT NULL DEFAULT 1, place integer NOT NULL DEFAULT 0) ENGINE=innodb');
		return $db->query($sql) ? 1 : -1;
	}

	/**
	 * @param DoliDB $db Database handler.
	 * @param Facture $invoice Invoice being printed.
	 * @return int|null Table id (0 = takeaway), null when unknown (not a TakePOS sale, or validated before this feature).
	 */
	public static function find($db, $invoice): ?int
	{
		$place = self::parse((string) $invoice->ref);
		if ($place !== null || (int) $invoice->id <= 0) {
			return $place;
		}
		$sql = 'SELECT place FROM '.MAIN_DB_PREFIX.'01resto_invoice_place WHERE fk_facture = '.((int) $invoice->id);
		$resql = @$db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		return $obj ? (int) $obj->place : null;
	}

	/**
	 * @param DoliDB $db Database handler.
	 * @param int $place Table id (> 0).
	 * @return string Table label from the TakePOS floor plan, or the id when it has none.
	 */
	public static function tableLabel($db, int $place): string
	{
		global $conf;
		$sql = 'SELECT label FROM '.MAIN_DB_PREFIX.'takepos_floor_tables WHERE rowid = '.$place.' AND entity = '.((int) $conf->entity);
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		return ($obj && trim((string) $obj->label) !== '') ? trim((string) $obj->label) : (string) $place;
	}
}
