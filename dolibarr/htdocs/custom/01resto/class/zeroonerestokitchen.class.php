<?php

declare(strict_types=1);

/** Build a kitchen job from the lines selected by TakePOS for one destination. */
final class ZeroOneRestoKitchen
{
	/** @param string $text User-visible text. @return string Plain printable text without ESC/POS controls. */
	public static function plain(string $text): string
	{
		$text = html_entity_decode(preg_replace('/<br\s*\/?\s*>/i', "\n", $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		return trim(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', '', strip_tags($text)));
	}

	/**
	 * @param array<object> $lines Invoice lines, including parent context.
	 * @param int $destination Native order printer number.
	 * @param array{title:string,table:string,user:string,date:string,note:string,context:string,orphan:string} $labels Localized header and labels.
	 * @return string Text with real line breaks and no financial fields.
	 */
	public static function build(array $lines, int $destination, array $labels): string
	{
		$indexed = []; $children = []; $selected = []; $seen = [];
		foreach ($lines as $line) {
			$id = (int) $line->id;
			$indexed[$id] = $line;
			$parent = (int) ($line->fk_parent_line ?? 0);
			$children[$parent][] = $id;
			if ((int) ($line->special_code ?? 0) === $destination) { $selected[$id] = true; }
		}
		// Supplements travel with a selected parent even when their catalogue category differs.
		$queue = array_keys($selected);
		$expanded = [];
		while ($queue) {
			$parent = array_pop($queue);
			if (isset($expanded[$parent])) { continue; }
			$expanded[$parent] = true;
			foreach ($children[$parent] ?? [] as $child) {
				if ((int) ($indexed[$child]->special_code ?? 0) !== 4) { $selected[$child] = true; $queue[] = $child; }
			}
		}
		$output = self::plain($labels['title'])."\n".self::plain($labels['table'])."\n".self::plain($labels['user'])."\n".self::plain($labels['date'])."\n\n";
		$emit = static function (int $id, int $depth, bool $context = false) use (&$emit, &$output, &$seen, $indexed, $children, $selected, $labels): void {
			if (isset($seen[$id]) || !isset($indexed[$id])) { return; }
			$seen[$id] = true; $line = $indexed[$id];
			$name = self::plain((string) ($line->product_label ?? $line->label ?? ''));
			$description = self::plain((string) ($line->desc ?? $line->description ?? ''));
			if ($name === '') { $name = $description; $description = ''; }
			$indent = str_repeat('  ', min($depth, 12));
			if ($context) { $output .= self::plain($labels['context']).' '.$name."\n"; }
			else {
				$quantity = self::plain((string) $line->qty);
				$output .= $indent.($depth > 0 ? '+ ' : '').$quantity.' x '.$name."\n";
				if ($description !== '' && $description !== $name) { $output .= $indent.'  '.self::plain($labels['note']).' '.str_replace("\n", "\n".$indent.'  ', $description)."\n"; }
			}
			foreach ($children[$id] ?? [] as $child) { if (isset($selected[$child])) { $emit($child, $depth + 1); } }
		};
		foreach ($lines as $line) {
			$id = (int) $line->id;
			if (!isset($selected[$id]) || isset($seen[$id])) { continue; }
			$parent = (int) ($line->fk_parent_line ?? 0);
			$root = $id; $trail = [];
			while (isset($indexed[$parent]) && !isset($trail[$parent])) { $trail[$parent] = true; $root = $parent; $parent = (int) ($indexed[$parent]->fk_parent_line ?? 0); }
			if (isset($selected[$root])) { $emit($root, 0); }
			elseif ($root !== $id) { $emit($root, 0, true); if (!isset($seen[$id])) { $emit($id, 1); } }
			else { $emit($id, 0); }
			$output .= "\n";
		}
		return $output;
	}
}
