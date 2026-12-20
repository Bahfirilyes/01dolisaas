<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$root=sys_get_temp_dir().'/01resto-log-test-'.bin2hex(random_bytes(5));
define('DOL_DATA_ROOT',$root);
function dol_syslog($message,$level=6): void {}
function dol_mkdir($path): int { return is_dir($path)||mkdir($path,0770,true) ? 1 : -1; }
function dol_move($from,$to,$mask=0,$overwrite=1): int { return rename($from,$to) ? 1 : -1; }
require dirname(__DIR__).'/class/zeroonerestokitchenlog.class.php';
ZeroOneRestoKitchenLog::record('rendered',1,123,2);
$file=$root.'/01resto/logs/01resto.log';
if(strpos(file_get_contents($file),'invoice=123')===false){throw new RuntimeException('Missing log');}
file_put_contents($file,str_repeat('x',10485760));
ZeroOneRestoKitchenLog::record('rotation',1,123,2);
if(!is_file($file.'.1')||strpos(file_get_contents($file),'rotation')===false){throw new RuntimeException('Rotation failed');}
foreach(glob($root.'/01resto/logs/*') as $path){unlink($path);}
rmdir($root.'/01resto/logs');rmdir($root.'/01resto');rmdir($root);
echo "PASS: dedicated log creation and rotation\n";
