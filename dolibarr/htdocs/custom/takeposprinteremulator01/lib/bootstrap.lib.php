<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/class/Emulator.php';

/** @return array<string,array{name:string,port:int}> Entity-scoped settings loaded by Dolibarr. */
function tpeSettings(): array
{
	$result = [];
	foreach (['cash' => 9101, 'kitchen' => 9102, 'waiter' => 9103] as $key => $port) {
		$prefix = 'TPE01_'.strtoupper($key);
		$result[$key] = ['name' => getDolGlobalString($prefix.'_NAME', $key), 'port' => getDolGlobalInt($prefix.'_PORT', $port)];
	}
	return $result;
}
