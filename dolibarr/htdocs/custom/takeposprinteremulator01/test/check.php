<?php

declare(strict_types=1);

require dirname(__DIR__).'/class/Emulator.php';
require dirname(__DIR__).'/class/EscposRenderer.php';
function dol_syslog($message, $level = 6): void {}
function check(bool $value, string $message): void
{
	if (!$value) { throw new RuntimeException($message); }
}
$renderer = new EscposRenderer();
$result = $renderer->render("\x1b@\x1ba\x01\x1bE\x01Hello <script>\n\x1bt\x10caf\xe9\n\x1dV\x00");
check(strpos($result['html'], 'café') !== false, 'Encoding');
check(strpos($result['html'], '<script>') === false, 'Escaping');
check(strpos($result['html'], 'font-weight:bold') !== false, 'Bold');
check(strpos($result['html'], 'text-align:center') !== false, 'Alignment');
check(strpos($result['html'], 'tpe-cut') !== false, 'Cut');
check($result['warnings'] === [], 'Supported commands');
$result = $renderer->render("A\x1d(\x00<script>");
check(count($result['warnings']) === 1 && strpos($result['html'], 'script') === false, 'Unknown binary safety');
$result = $renderer->render("\x1dv0\0\x01\x00\x01\x00\x80");
check(strpos($result['html'], 'data:image/png;base64,') !== false, 'Raster');
$result = $renderer->render("\x1dv0\0\x01\x00\x05\x00\x80");
check(in_array('RASTER', $result['warnings'], true), 'Truncated raster');
$root = sys_get_temp_dir().'/tpe-test-'.bin2hex(random_bytes(5));
$emulator = new Emulator($root, 1, []);
for ($i = 0; $i < 102; $i++) { $emulator->save('cash', 'private receipt '.$i); }
check(count($emulator->jobs('cash')) === 100, 'Retention');
check(file_get_contents($emulator->jobs('cash')[0]) === 'private receipt 101', 'Latest');
check((new Emulator($root, 2, []))->jobs('cash') === [], 'Entity isolation');
$log = file_get_contents($root.'/takeposprinteremulator01/logs/takeposprinteremulator01.log');
check(strpos($log, 'private receipt') === false, 'No receipt in logs');
$logpath = $root.'/takeposprinteremulator01/logs/takeposprinteremulator01.log';
file_put_contents($logpath, str_repeat('x', 10485760));
$emulator->log('rotation test');
check(is_file($logpath.'.1'), 'Rotation');
function clean(string $path): void {
	foreach (scandir($path) as $name) { if ($name === '.' || $name === '..') { continue; } $child = $path.'/'.$name; is_dir($child) ? clean($child) : unlink($child); }
	rmdir($path);
}
clean($root);
echo "PASS: encoding, escaping, formatting, cut, raster, malformed stream, retention, entities, logging, rotation\n";
