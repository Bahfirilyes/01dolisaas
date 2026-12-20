<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
define('DOL_DOCUMENT_ROOT', dirname(__DIR__, 3));
require DOL_DOCUMENT_ROOT.'/includes/mike42/escpos-php/autoload.php';
require dirname(__DIR__).'/class/zeroonerestoreceiptqr.class.php';
function qrCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$url = 'https://delicate-meadow-1cad.bahfnes.workers.dev/merci';
qrCheck(ZeroOneRestoReceiptQr::normalizeUrl('  '.$url.' ') === $url, 'Trimmed valid URL');
qrCheck(ZeroOneRestoReceiptQr::normalizeUrl('') === '', 'Empty URL disables the QR');
foreach (array('javascript:alert(1)', 'ftp://x.dz', 'merci', 'https://exa mple.com', 'https://'.str_repeat('a', 600).'.dz') as $bad) {
    $rejected = false;
    try { ZeroOneRestoReceiptQr::normalizeUrl($bad); } catch (RuntimeException $e) { $rejected = $e->getMessage() === 'RestoReceiptQrInvalidUrl'; }
    qrCheck($rejected, 'Rejected '.substr($bad, 0, 30));
}
qrCheck(ZeroOneRestoReceiptQr::normalizeCaption("Merci !\n\tSuivez-nous ") === 'Merci ! Suivez-nous', 'Caption on one line');

$matrix = ZeroOneRestoReceiptQr::matrix($url);
qrCheck(count($matrix) >= 21 && count($matrix) === count($matrix[0]), 'Square QR matrix');
$scale80 = ZeroOneRestoReceiptQr::scale(count($matrix), 48);
$scale58 = ZeroOneRestoReceiptQr::scale(count($matrix), 32);
qrCheck((count($matrix) + 8) * $scale80 <= 576 && (count($matrix) + 8) * $scale58 <= 384, 'QR fits 80 mm and 58 mm paper');

$connector = new \Mike42\Escpos\PrintConnectors\DummyPrintConnector();
$printer = new \Mike42\Escpos\Printer($connector);
ZeroOneRestoReceiptQr::render($printer, $url, 'Merci ! Suivez-nous', 48);
$data = $connector->getData();
$printer->close();
qrCheck(strpos($data, 'Merci ! Suivez-nous') !== false, 'Caption printed');
qrCheck(strpos($data, "\x1dv0") !== false, 'QR printed as raster image (GS v 0)');
qrCheck(strpos($data, "\x1d(k") === false, 'No native QR command needed');

// Save the QR image for a scan check.
$image = ZeroOneRestoReceiptQr::image($matrix, $scale80);
imagepng($image, sys_get_temp_dir().'/01resto_receipt_qr_test.png');
echo "PASS: URL validation, caption, QR matrix, paper width, raster ESC/POS output\n";
