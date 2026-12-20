<?php

declare(strict_types=1);

/** Dedicated bounded logging, without receipt contents. */
final class ZeroOneRestoKitchenLog
{
	/** @param string $event Technical event. @param int $entity Entity ID. @param int $invoice Invoice ID. @param int $destination Order destination. @return void */
	public static function record(string $event, int $entity, int $invoice, int $destination): void
	{
		$message = '01resto kitchen action='.$event.' entity='.$entity.' invoice='.$invoice.' destination='.$destination;
		dol_syslog($message);
		$lock = null;
		try {
			$directory = DOL_DATA_ROOT.'/01resto/logs';
			if (dol_mkdir($directory) < 0) { throw new RuntimeException('Log directory'); }
			$lock = fopen($directory.'/rotation.lock', 'c');
			if (!$lock || !flock($lock, LOCK_EX)) { throw new RuntimeException('Log lock'); }
			$file = $directory.'/01resto.log';
			clearstatcache(true, $file);
			if (is_file($file) && filesize($file) >= 10485760) {
				for ($i = 4; $i >= 1; $i--) { if (is_file($file.'.'.$i)) { dol_move($file.'.'.$i, $file.'.'.($i + 1), 0, 1); } }
				dol_move($file, $file.'.1', 0, 1);
			}
			if (file_put_contents($file, gmdate('c').' INFO '.$message."\n", FILE_APPEND) === false) { throw new RuntimeException('Log write'); }
		} catch (Throwable $error) {
			dol_syslog('01resto kitchen logging unavailable', LOG_ERR);
		} finally {
			if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
		}
	}
}
