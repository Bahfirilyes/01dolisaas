#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$entity = filter_var($argv[1] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($entity === false) { fwrite(STDERR, "Invalid entity\n"); exit(1); }
// Load the selected entity before Dolibarr loads its constants.
$_GET['entity'] = $entity;
chdir(dirname(__DIR__, 3));
require getcwd().'/master.inc.php';
require dirname(__DIR__).'/lib/bootstrap.lib.php';
$conf->entity = $entity;
$conf->setValues($db);
$langs->load('takeposprinteremulator01@takeposprinteremulator01');
$emulator = new Emulator(DOL_DATA_ROOT, $entity, tpeSettings());
Emulator::directory($emulator->root);
$lock = fopen($emulator->root.'/receiver.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { fwrite(STDERR, "Receiver already running\n"); exit(1); }
$servers = []; $clients = [];
try {
	foreach ($emulator->settings as $name => $setting) {
		$port = $setting['port'];
		if ($port < 1024 || $port > 65535) { throw new RuntimeException('Invalid port'); }
		$server = @stream_socket_server('tcp://127.0.0.1:'.$port, $code, $message);
		if (!$server) { throw new RuntimeException('Cannot bind destination='.$name.' port='.$port); }
		stream_set_blocking($server, false);
		$servers[(int) $server] = [$server, $name];
	}
	$emulator->log('receiver start');
	echo $langs->transnoentities('TpeRunning')." — Ctrl+C\n";
	while (true) {
		file_put_contents($emulator->root.'/heartbeat.json.tmp', json_encode(['time' => time(), 'settings' => $emulator->settings]), LOCK_EX);
		rename($emulator->root.'/heartbeat.json.tmp', $emulator->root.'/heartbeat.json');
		$read = array_merge(array_column($servers, 0), array_column($clients, 0));
		$write = $except = null;
		if (@stream_select($read, $write, $except, 1) === false) { throw new RuntimeException('Select failed'); }
		foreach ($read as $socket) {
			$key = (int) $socket;
			if (isset($servers[$key])) {
				$client = stream_socket_accept($socket, 0);
				if ($client) {
					if (count($clients) >= 32) { fclose($client); continue; }
					stream_set_blocking($client, false);
					$clients[(int) $client] = [$client, $servers[$key][1], '', microtime(true)];
				}
				continue;
			}
			$chunk = fread($socket, 65536);
			if ($chunk === false) { fclose($socket); unset($clients[$key]); $emulator->log('read failed', 'ERROR'); continue; }
			$clients[$key][2] .= $chunk;
			if ($chunk !== '') { $clients[$key][3] = microtime(true); }
			if (strlen($clients[$key][2]) > 8388608) { fclose($socket); unset($clients[$key]); $emulator->log('job exceeds 8 MiB', 'WARNING'); continue; }
			if (feof($socket)) {
				[, $name, $data] = $clients[$key];
				if ($data !== '') { $emulator->save($name, $data); }
				fclose($socket); unset($clients[$key]);
			}
		}
		foreach ($clients as $key => $client) {
			if (microtime(true) - $client[3] > 60) { fclose($client[0]); unset($clients[$key]); $emulator->log('idle connection discarded', 'WARNING'); }
		}
	}
} catch (Throwable $error) {
	$emulator->log('receiver failure '.$error->getMessage(), 'ERROR');
	fwrite(STDERR, $error->getMessage().PHP_EOL);
	exit(1);
} finally {
	foreach ($servers as $server) { fclose($server[0]); }
	foreach ($clients as $client) { fclose($client[0]); }
	flock($lock, LOCK_UN); fclose($lock);
}
