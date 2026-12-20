<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
define('DOL_DOCUMENT_ROOT', dirname(__DIR__, 3));
require_once dirname(__DIR__).'/class/zeroonerestoofflinemenu.class.php';
function qrCheck($value, $message) { if (!$value) throw new RuntimeException($message); }
function qrReject($text, $message) {
    try { ZeroOneRestoOfflineMenu::encode($text); }
    catch (RuntimeException $error) { qrCheck($error->getMessage()===$message, 'Wrong QR error: '.$error->getMessage()); return; }
    throw new RuntimeException('Expected rejection: '.$message);
}
$menu="MisterGosto\r\nMENU\r\n\r\nPizza chèvre : 500 DZD\r\nCafé : 100 DZD";
$qr=ZeroOneRestoOfflineMenu::encode($menu);
$expected=str_replace("\r\n", "\n", $menu);
qrCheck($qr['text']===$expected && $qr['bytes']===strlen($expected), 'QR text must retain names, accents, prices and newlines');
qrCheck(!str_contains($qr['text'],'http'), 'Default QR must be self-contained text');
qrCheck(substr($qr['png'],0,8)==="\x89PNG\r\n\x1a\n",'Expected PNG image');
$image=imagecreatefromstring($qr['png']);
$native=new TCPDF2DBarcode($expected,'QRCODE,M');
$matrix=$native->getBarcodeArray();
qrCheck($matrix['code']===$expected,'Encoded QR payload must equal the full menu');
qrCheck(imagesx($image)===($matrix['num_cols']+8)*6 && imagesy($image)===($matrix['num_rows']+8)*6,'QR dimensions or quiet zone wrong');
foreach($matrix['bcode'] as $y=>$row) {
    foreach($row as $x=>$cell) {
        $pixel=imagecolorat($image,($x+4)*6+3,($y+4)*6+3)&0xFFFFFF;
        qrCheck($pixel===($cell ? 0x000000:0xFFFFFF),'PNG module differs from encoded QR matrix');
    }
}
for($x=0;$x<imagesx($image);$x++) qrCheck((imagecolorat($image,$x,0)&0xFFFFFF)===0xFFFFFF,'Quiet zone must be opaque white');
imagedestroy($image);
echo "PASS: complete offline text payload, UTF-8 accents, PNG matrix and quiet zone\n";
qrReject('  ', 'RestoQrEmpty');
qrReject("Bad \xFF", 'RestoQrInvalidText');
qrReject('https://example.com/menu', 'RestoQrTextOnly');
qrReject(str_repeat('a',2001), 'RestoQrTooLong');
qrReject(str_repeat('é',1001), 'RestoQrTooLong');
qrCheck(ZeroOneRestoOfflineMenu::normalize("MENU\x00\nPizza\t500 DZD")==="MENU\nPizza\t500 DZD",'Unsafe control bytes must be stripped');
$max=ZeroOneRestoOfflineMenu::encode(str_repeat('a',2000));
qrCheck($max['bytes']===2000 && $max['modules']>0,'Capacity boundary must remain encodable');
echo "PASS: invalid/empty/link-only/oversized input rejected; byte limit and maximum payload verified\n";
