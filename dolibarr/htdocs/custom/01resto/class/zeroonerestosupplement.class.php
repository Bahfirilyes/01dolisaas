<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * TakePOS supplements organised in sub-categories (e.g. "Supplement > Fromage", "Supplement > Viande").
 * Native TakePOS only reads products placed directly in TAKEPOS_SUPPLEMENTS_CATEGORY.
 */
class ZeroOneRestoSupplement
{
	/** Option "Supplement sub-categories" of the 01Resto setup page (on by default). */
	public static function enabled(): bool
	{
		return getDolGlobalInt('ZEROONERESTO_SUPPLEMENT_SUBCATS', 1) > 0;
	}

	/**
	 * Number of products per category.
	 * @param DoliDB $db Database
	 * @param int[] $categoryIds Categories
	 * @return array<int,int>
	 */
	public static function productCounts($db, array $categoryIds): array
	{
		$ids = array_filter(array_map('intval', $categoryIds));
		$counts = array();
		if (!$ids) {
			return $counts;
		}
		$sql = 'SELECT fk_categorie, COUNT(*) as nb FROM '.MAIN_DB_PREFIX.'categorie_product WHERE fk_categorie IN ('.$db->sanitize(implode(',', $ids)).') GROUP BY fk_categorie';
		$resql = $db->query($sql);
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$counts[(int) $obj->fk_categorie] = (int) $obj->nb;
		}
		return $counts;
	}

	/**
	 * Categories strictly below $rootId, in tree order of discovery.
	 * @param array<array{id:int,fk_parent:int}> $categories Flat category list (get_full_arbo format)
	 * @param int $rootId Supplement root category
	 * @return array<int,array> Descendants keyed by id
	 */
	public static function descendants(array $categories, int $rootId): array
	{
		if ($rootId <= 0) {
			return array();
		}
		$children = array();
		foreach ($categories as $category) {
			$children[(int) $category['fk_parent']][] = $category;
		}
		$result = array();
		$queue = array($rootId);
		while ($queue) {
			$parent = array_shift($queue);
			foreach ($children[$parent] ?? array() as $category) {
				$id = (int) $category['id'];
				if ($id === $rootId || isset($result[$id])) {
					continue;	// Cycles are bounded.
				}
				$result[$id] = $category;
				$queue[] = $id;
			}
		}
		return $result;
	}

	/**
	 * Supplement sub-categories in the shape TakePOS's "subcategories" JS array uses.
	 * @param DoliDB $db Database
	 * @param int $rootId Supplement root category
	 * @return array<int,array>
	 */
	public static function tree($db, int $rootId): array
	{
		if ($rootId <= 0) {
			return array();
		}
		require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
		$categorie = new Categorie($db);
		$all = $categorie->get_full_arbo('product', $rootId, 1);
		if (!is_array($all)) {
			return array();
		}
		$tree = array();
		foreach (self::descendants($all, $rootId) as $category) {
			$tree[] = array(
				'rowid' => (int) $category['id'],
				'id' => (int) $category['id'],
				'fk_parent' => (int) $category['fk_parent'],
				'label' => (string) $category['label'],
				'description' => (string) ($category['description'] ?? ''),
			);
		}
		usort($tree, static function ($a, $b) {
			return strcasecmp($a['label'], $b['label']);
		});
		return $tree;
	}

	/**
	 * Whether the product belongs to a sub-category of the supplement root (the root itself is native).
	 * @param DoliDB $db Database
	 * @param int $productId Product
	 * @param int $rootId Supplement root category
	 */
	public static function inSubCategory($db, int $productId, int $rootId): bool
	{
		$ids = array_column(self::tree($db, $rootId), 'id');
		if ($productId <= 0 || !$ids) {
			return false;
		}
		$sql = 'SELECT COUNT(*) as nb FROM '.MAIN_DB_PREFIX.'categorie_product WHERE fk_product = '.((int) $productId)
			.' AND fk_categorie IN ('.$db->sanitize(implode(',', array_map('intval', $ids))).')';
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		return $obj && (int) $obj->nb > 0;
	}
}
