<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__).'/class/zeroonerestoplace.class.php';
function placeCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
placeCheck(ZeroOneRestoPlace::parse('(PROV-POS1-5)') === 5, 'Table 5');
placeCheck(ZeroOneRestoPlace::parse('(PROV-POS2-12)') === 12, 'Table 12, terminal 2');
placeCheck(ZeroOneRestoPlace::parse('(PROV-POS1-0)') === 0, 'Counter = takeaway');
placeCheck(ZeroOneRestoPlace::parse('(PROV-POS1-0-3)') === 0, 'Counter sale 3 = takeaway');
placeCheck(ZeroOneRestoPlace::parse('FA2612-0042') === null, 'Validated ref unknown');
placeCheck(ZeroOneRestoPlace::parse('(PROV42)') === null, 'Backoffice draft unknown');
echo "PASS: table parsed from TakePOS draft refs, counter sales are takeaway, other refs unknown\n";
