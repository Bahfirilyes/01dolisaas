<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/class/zeroonerestodashboard.class.php';
function dashCheck($value,$message) { if (!$value) throw new RuntimeException($message); }
function dashReject($call,$expected) {
    try { $call(); } catch (RuntimeException $error) { dashCheck($error->getMessage()===$expected,'Unexpected error '.$error->getMessage()); return; }
    throw new RuntimeException('Expected '.$expected);
}
dashCheck(count(ZeroOneRestoDashboard::range('2024-01-01','2024-12-31')['days'])===366,'Leap year must allow 366 days');
dashCheck(ZeroOneRestoDashboard::range('2026-12-31','2026-12-31')['next']==='2027-01-01','Year boundary incorrect');
foreach (array(array('2026-02-30','2026-03-01'),array('2026-12-02','2026-12-01'),array('2024-01-01','2025-01-01'),array("2026-01-01\0",'2026-01-01')) as $dates) dashReject(fn()=>ZeroOneRestoDashboard::range($dates[0],$dates[1]),'RestoDashInvalidDates');
dashCheck(ZeroOneRestoDashboard::weekStart('2026-11-29',6)==='2026-11-28','Saturday week from Sunday');
dashCheck(ZeroOneRestoDashboard::weekStart('2026-11-28',6)==='2026-11-28','Saturday week from Saturday');
dashCheck(ZeroOneRestoDashboard::weekStart('2026-12-04',6)==='2026-11-28','Saturday week from Friday');
dashCheck(ZeroOneRestoDashboard::weekStart('2027-01-01',6)==='2026-12-26','Saturday week across years');
dashCheck(ZeroOneRestoDashboard::weekStart('2026-11-29',1)==='2026-11-23','Monday week from Sunday');
dashCheck(ZeroOneRestoDashboard::weekStart('2026-11-29',0)==='2026-11-29','Sunday week from Sunday');
dashCheck(ZeroOneRestoDashboard::weekStart('2026-11-29',42)==='2026-11-23','Invalid first weekday falls back to Monday');
dashReject(fn()=>ZeroOneRestoDashboard::weekStart('2026-02-30',6),'RestoDashInvalidDates');
require_once dirname(__DIR__).'/class/zeroonerestoprofit.class.php';
dashCheck(abs(ZeroOneRestoProfit::spread(700,'2026-11-23','2026-11-29','2026-11-29','2026-11-29')-100)<1e-9,'One day of a weekly salary');
dashCheck(abs(ZeroOneRestoProfit::spread(700,'2026-11-23','2026-11-29','2026-11-01','2026-11-30')-700)<1e-9,'Whole salary inside the month');
dashCheck(abs(ZeroOneRestoProfit::spread(310,'2026-12-01','2026-12-31','2026-11-30','2026-12-02')-20)<1e-9,'Overlap across months');
dashCheck(ZeroOneRestoProfit::spread(700,'2026-11-23','2026-11-29','2026-11-30','2026-12-05')===0.0,'No overlap');
dashCheck(ZeroOneRestoProfit::spread(700,'2026-11-29','2026-11-23','2026-11-23','2026-11-29')===0.0,'Inverted period ignored');
echo "PASS: calendar limits, configurable week start, invalid input and salary spreading\n";
