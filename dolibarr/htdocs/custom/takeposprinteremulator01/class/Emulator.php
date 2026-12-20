<?php

declare(strict_types=1);

/** Shared storage, configuration and bounded runtime logging. */
final class Emulator
{
	/** @var string Data directory for one entity. */
	public string $root;
	/** @var array<string,array{name:string,port:int}> Destination settings. */
	public array $settings;

	/** @param string $dataRoot Dolibarr data root. @param int $entity Entity ID. @param array<string,array{name:string,port:int}> $settings Settings. */
	public function __construct(string $dataRoot, int $entity, array $settings)
	{
		$this->root = $dataRoot.'/takeposprinteremulator01/'.$entity;
		$this->settings = $settings;
	}

	/** @param string $path Directory. @return void */
	public static function directory(string $path): void
	{
		if (!is_dir($path) && !mkdir($path, 0770, true) && !is_dir($path)) {
			throw new RuntimeException('Directory unavailable');
		}
	}

	/** @param string $event Event without receipt content. @param string $level Severity. @return void */
	public function log(string $event, string $level = 'INFO'): void
	{
		$directory = dirname($this->root).'/logs';
		try {
			self::directory($directory);
			$lock = fopen($directory.'/rotation.lock', 'c');
			if (!$lock || !flock($lock, LOCK_EX)) { throw new RuntimeException('Log lock'); }
			$path = $directory.'/takeposprinteremulator01.log';
			if (is_file($path) && filesize($path) >= 10485760) {
				for ($i = 4; $i >= 1; $i--) {
					if (is_file($path.'.'.$i)) { rename($path.'.'.$i, $path.'.'.($i + 1)); }
				}
				rename($path, $path.'.1');
			}
			$result = file_put_contents($path, gmdate('c').' '.$level.' takeposprinteremulator01 entity='.basename($this->root).' '.$event."\n", FILE_APPEND);
			flock($lock, LOCK_UN); fclose($lock);
			if ($result === false) { throw new RuntimeException('Log write'); }
		} catch (Throwable $e) {
			dol_syslog('takeposprinteremulator01 logging unavailable', LOG_ERR);
		}
		dol_syslog('takeposprinteremulator01 '.$event, $level === 'ERROR' ? LOG_ERR : LOG_INFO);
	}

	/** @param string $destination Destination key. @return string[] Paths ordered newest first. */
	public function jobs(string $destination): array
	{
		$files = glob($this->root.'/'.$destination.'/*.bin') ?: [];
		rsort($files);
		return $files;
	}

	/** @param string $destination Destination key. @param string $data Raw bytes. @return void */
	public function save(string $destination, string $data): void
	{
		$directory = $this->root.'/'.$destination;
		self::directory($directory);
		$path = $directory.'/'.sprintf('%020.6f', microtime(true)).'-'.bin2hex(random_bytes(6)).'.bin';
		if (file_put_contents($path.'.tmp', $data, LOCK_EX) !== strlen($data) || !rename($path.'.tmp', $path)) {
			throw new RuntimeException('Capture write failed');
		}
		foreach (array_slice($this->jobs($destination), 100) as $old) { unlink($old); }
		$this->log('received destination='.$destination.' bytes='.strlen($data));
	}
}
