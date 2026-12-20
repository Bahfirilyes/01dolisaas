<?php

declare(strict_types=1);
require_once __DIR__.'/zeroonerestokitchen.class.php';

/** Customer receipt lines: grouped supplements and a single gross total. */
final class ZeroOneRestoCash
{
	/**
	 * @param array<object> $lines Invoice lines, including supplements.
	 * @param float $total Invoice gross total in the selected currency.
	 * @param callable(float):string $format Native monetary formatter.
	 * @param bool $multicurrency Select multicurrency line totals.
	 * @param int $columns Receipt character width.
	 * @param array{0:string,1:string}|null $header Column titles printed above the lines (left: quantity x article, right: price).
	 * @return string Receipt body; no product references, descriptions or tax subtotals.
	 */
	public static function build(array $lines, float $total, callable $format, bool $multicurrency = false, int $columns = 48, ?array $header = null): string
	{
		$indexed = []; $children = []; $seen = []; $output = '';
		foreach ($lines as $line) { $id = (int) $line->id; $indexed[$id] = $line; $children[(int) ($line->fk_parent_line ?? 0)][] = $id; }
		$columns = max(24, min(80, $columns));
		$pair = static function (string $left, string $right) use ($columns): string {
			$space = $columns - mb_strwidth($left, 'UTF-8') - mb_strwidth($right, 'UTF-8');
			return $space > 0 ? $left.str_repeat(' ', $space).$right."\n" : $left."\n".str_repeat(' ', max(0, $columns - mb_strwidth($right, 'UTF-8'))).$right."\n";
		};
		$emit = static function (int $id, int $depth) use (&$emit, &$output, &$seen, $indexed, $children, $format, $multicurrency, $pair): void {
			if (isset($seen[$id])) { return; }
			$seen[$id] = true; $line = $indexed[$id];
			$name = ZeroOneRestoKitchen::plain((string) ($line->product_label ?? $line->label ?? ''));
			if ($name === '') { $name = ZeroOneRestoKitchen::plain((string) ($line->desc ?? $line->description ?? '')); }
			$left = str_repeat('  ', min($depth, 12)).($depth ? '+ ' : '').ZeroOneRestoKitchen::plain((string) $line->qty).' x '.$name;
			$amount = (float) ($multicurrency ? $line->multicurrency_total_ttc : $line->total_ttc);
			$output .= $pair($left, $format($amount));
			foreach ($children[$id] ?? [] as $child) { $emit($child, $depth + 1); }
		};
		if ($header !== null) {
			$output .= $pair((string) $header[0], (string) $header[1]).str_repeat('-', $columns)."\n";
		}
		foreach ($lines as $line) {
			$id = (int) $line->id;
			if (isset($seen[$id])) { continue; }
			$root = $id; $trail = [];
			while (!isset($trail[$root]) && isset($indexed[(int) ($indexed[$root]->fk_parent_line ?? 0)])) { $trail[$root] = true; $root = (int) $indexed[$root]->fk_parent_line; }
			$emit($root, 0);
		}
		return $output."\n".$pair('Total', $format($total));
	}
}
