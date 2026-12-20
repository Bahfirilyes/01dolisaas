<?php

declare(strict_types=1);

/** Conservative ESC/POS decoder: unsupported binary commands stop rendering. */
final class EscposRenderer
{
	/** @param string $data Raw print stream. @return array{html:string,warnings:string[]} Safe rendered markup and diagnostics. */
	public function render(string $data): array
	{
		$html = ''; $warnings = []; $text = ''; $align = 'left'; $bold = false; $underline = false;
		$width = 1; $height = 1; $font = 12; $encoding = 'CP437';
		$flush = static function () use (&$html, &$text, &$align, &$bold, &$underline, &$width, &$height, &$font, &$encoding): void {
			if ($text === '') { return; }
			$decoded = iconv($encoding, 'UTF-8//IGNORE', $text);
			$html .= '<span style="font-size:'.($font * $height).'px;font-weight:'.($bold ? 'bold' : 'normal').';text-decoration:'.($underline ? 'underline' : 'none').';letter-spacing:'.(($width - 1) * $font / 2).'px">'.htmlspecialchars($decoded === false ? '' : $decoded, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</span>';
			$text = '';
		};
		$html = '<div style="text-align:left">';
		$n = strlen($data);
		for ($i = 0; $i < $n;) {
			$c = ord($data[$i++]);
			if ($c >= 32 && $c !== 127) { $text .= chr($c); continue; }
			if ($c === 10) { $flush(); $html .= '<br>'; continue; }
			if ($c === 13 || $c === 0) { continue; }
			$flush();
			if (!in_array($c, [27, 29, 28, 16], true) || $i >= $n) { $warnings[] = sprintf('0x%02X @%d', $c, $i - 1); continue; }
			$cmd = ord($data[$i++]);
			$need = static function (int $count) use (&$i, $n): bool { return $i + $count <= $n; };
			if ($c === 27 && $cmd === 64) { $bold = $underline = false; $width = $height = 1; $font = 12; $encoding = 'CP437'; $html .= '</div><div style="text-align:left">'; continue; }
			if ($c === 27 && in_array($cmd, [97, 69, 45, 77, 116, 33, 100, 74, 51, 32, 82], true) && $need(1)) {
				$v = ord($data[$i++]);
				if ($cmd === 97) { $align = [0 => 'left', 1 => 'center', 2 => 'right'][$v % 48] ?? 'left'; $html .= '</div><div style="text-align:'.$align.'">'; }
				if ($cmd === 69) { $bold = ($v & 1) !== 0; }
				if ($cmd === 45) { $underline = !in_array($v, [0, 48], true); }
				if ($cmd === 77) { $font = in_array($v, [1, 49], true) ? 9 : 12; }
				if ($cmd === 116) { $encoding = [0 => 'CP437', 2 => 'CP850', 3 => 'CP860', 4 => 'CP863', 5 => 'CP865', 16 => 'Windows-1252', 19 => 'CP858'][$v] ?? 'CP437'; if (!in_array($v, [0,2,3,4,5,16,19], true)) { $warnings[] = 'ESC t '.$v; } }
				if ($cmd === 33) { $bold = (bool) ($v & 8); $height = ($v & 16) ? 2 : 1; $width = ($v & 32) ? 2 : 1; }
				if ($cmd === 100) { $html .= str_repeat('<br>', min($v, 100)); }
				if ($cmd === 74) { $html .= '<div style="height:'.min($v, 255).'px"></div>'; }
				if (in_array($cmd, [51,32,82], true)) { $warnings[] = 'ESC '.chr($cmd).' '.$v; }
				continue;
			}
			if ($c === 29 && $cmd === 33 && $need(1)) { $v = ord($data[$i++]); $width = (($v >> 4) & 7) + 1; $height = ($v & 7) + 1; continue; }
			if ($c === 29 && $cmd === 86 && $need(1)) { $v = ord($data[$i++]); if (in_array($v, [65,66], true) && $need(1)) { $i++; } $html .= '<hr class="tpe-cut">'; continue; }
			if ($c === 27 && $cmd === 112 && $need(3)) { $i += 3; $warnings[] = 'DRAWER'; continue; }
			if ($c === 27 && $cmd === 66 && $need(2)) { $i += 2; $warnings[] = 'BUZZER'; continue; }
			if ($c === 29 && $cmd === 118 && $need(6) && ord($data[$i]) === 48) {
				$i += 2; $w = ord($data[$i]) + 256 * ord($data[$i + 1]); $h = ord($data[$i + 2]) + 256 * ord($data[$i + 3]); $i += 4;
				$size = $w * $h;
				if (!$need($size) || $w > 128 || $h > 4096 || $w === 0 || $h === 0) { $warnings[] = 'RASTER'; break; }
				if (function_exists('imagecreatetruecolor')) {
					$img = imagecreatetruecolor($w * 8, $h); imagefill($img, 0, 0, 0xffffff);
					for ($y = 0; $y < $h; $y++) { for ($x = 0; $x < $w * 8; $x++) { if (ord($data[$i + $y * $w + intdiv($x, 8)]) & (128 >> ($x % 8))) { imagesetpixel($img, $x, $y, 0); } } }
					ob_start(); imagepng($img); $png = ob_get_clean(); imagedestroy($img);
					$html .= '<img alt="" style="max-width:100%;image-rendering:pixelated" src="data:image/png;base64,'.base64_encode($png).'">';
				} else { $warnings[] = 'GD'; }
				$i += $size; continue;
			}
			if ($c === 27 && $cmd === 50) { continue; }
			if ($c === 27 && $cmd === 42 && $need(3)) {
				$mode = ord($data[$i++]); $columns = ord($data[$i]) + 256 * ord($data[$i + 1]); $i += 2;
				$rows = ($mode & 32) ? 24 : 8; $bytes = intdiv($rows, 8); $size = $columns * $bytes;
				if (!$need($size) || $columns > 1024 || $columns < 1) { $warnings[] = 'COLUMN'; break; }
				$raster = str_repeat("\0", (int) ceil($columns / 8) * $rows); $stride = (int) ceil($columns / 8);
				for ($x = 0; $x < $columns; $x++) {
					for ($y = 0; $y < $rows; $y++) {
						if (ord($data[$i + $x * $bytes + intdiv($y, 8)]) & (128 >> ($y % 8))) {
						$offset = $y * $stride + intdiv($x, 8); $raster[$offset] = chr(ord($raster[$offset]) | (128 >> ($x % 8)));
						}
					}
				}
				$bitmap = "\x1dv0\0".pack('vv', $stride, $rows).$raster;
				$nested = $this->render($bitmap); $html .= $nested['html']; $warnings = array_merge($warnings, $nested['warnings']);
				$i += $size; continue;
			}
			if ($c === 29 && $cmd === 40 && $need(3)) {
				$kind = ord($data[$i++]); $length = ord($data[$i]) + 256 * ord($data[$i + 1]); $i += 2;
				if (!$need($length)) { $warnings[] = 'TRUNCATED'; break; }
				if ($kind === 76 && $length >= 2 && ord($data[$i]) === 48) {
					$function = ord($data[$i + 1]);
					if ($function === 112 && $length >= 10) {
						$width = ord($data[$i + 6]) + 256 * ord($data[$i + 7]); $height = ord($data[$i + 8]) + 256 * ord($data[$i + 9]);
						$stride = (int) ceil($width / 8);
						if ($stride * $height !== $length - 10) { $warnings[] = 'GRAPHICS'; $i += $length; continue; }
						$nested = $this->render("\x1dv0\0".pack('vv', $stride, $height).substr($data, $i + 10, $length - 10));
						$html .= $nested['html']; $warnings = array_merge($warnings, $nested['warnings']);
						$i += $length; continue;
					}
					if ($function === 50) { $i += $length; continue; }
				}
				$warnings[] = $kind === 107 ? 'QR' : ($kind === 76 ? 'GRAPHICS' : 'GS (');
				$i += $length; continue;
			}
			if ($c === 29 && $cmd === 107 && $need(1)) {
				$kind = ord($data[$i++]);
				if ($kind >= 65 && $need(1)) { $length = ord($data[$i++]); if (!$need($length)) { $warnings[] = 'TRUNCATED'; break; } $i += $length; }
				else { $end = strpos($data, "\0", $i); if ($end === false) { $warnings[] = 'TRUNCATED'; break; } $i = $end + 1; }
				$warnings[] = 'BARCODE'; continue;
			}
			$warnings[] = sprintf('0x%02X 0x%02X @%d', $c, $cmd, $i - 2);
			break;
		}
		$flush();
		return ['html' => $html.'</div>', 'warnings' => array_values(array_unique($warnings))];
	}
}
