<?php

/**
 * NGC-VOLUME-MANAGER v2.8.0 - Component
 *
 * © 2026 Abyss Morgan
 *
 * This component is free to use in both non-commercial and commercial projects.
 * No attribution required, but appreciated.
 */

declare(strict_types=1);

namespace App\Tools;

use Throwable;
use App\Tool;
use App\VolumeManager;
use NGC\Core\StopLoopException;
use App\Services\VolumeDictionary as VD;
use App\Services\VolumeIntegrity as VI;

/**
 * Class VolumeCheckDuplicates
 * Checks for duplicate files in a volume based on checksums.
 */
final class VolumeCheckDuplicates extends Tool {

	/**
	 * Tool id.
	 * @var int
	 */
	public const int TOOL_ID = 0x1002;

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume check duplicates';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-check-duplicates';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<volume_id>';

	/**
	 * The core VolumeManager instance.
	 * @var VolumeManager
	 */
	private VolumeManager $core;

	/**
	 * Lock handlers list.
	 * @var array
	 */
	private array $locks = [];

	/**
	 * Constructor.
	 * @param VolumeManager $core The core VolumeManager instance.
	 */
	public function __construct(VolumeManager $core){
		$this->core = $core;
	}

	/**
	 * Handles CLI mode for checking duplicates.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		if(!isset($this->core->arguments[0])){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}
		$volume_id = $this->core->arguments[0] ?? '';
		$disk = $this->core->manager->get_path_by_volume_id($volume_id);
		if(\is_null($disk)){
			$this->core->echo("Volume $volume_id not found");
			return false;
		}
		return $this->execute($disk);
	}

	/**
	 * Handles interactive mode for checking duplicates.
	 * @return false Always false.
	 */
	public function interactive() : false {
		while(true){
			$disk = $this->core->manager->select_volume("Volume: ", true, true);
			if($disk === false) return false;
			$this->execute($disk);
			$this->core->clear(true);
			$this->core->init_logs();
		}
	}

	/**
	 * Executes the duplicate check operation.
	 * @param string $disk The disk path of the volume.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute(string $disk) : bool {
		$database = $this->core->get_path("$disk/{$this->core->manager->path_volume_db}");
		if(!\file_exists($database)){
			$this->core->manager->log_error("File not found \"$database\"", $this->core->interactive);
		} else {
			$volume_config = $this->core->manager->get_volume_config($disk);

			$volume_name = $volume_config->get('group_name')." > ".$volume_config->get('name');
			
			$this->core->manager->set_curl_callback_volume($volume_config->get('NGC_VM_CURL_CALLBACK'), self::TOOL_ID, self::TOOL_NAME, $volume_config->get('volume_id'), $volume_name);
			$this->core->manager->send_log("Info", "Start operation");

			$this->locks = [];
			$stats = [];

			$this->core->write_log("CREATE \"{$this->core->manager->file_process}\"");
			\file_put_contents($this->core->manager->file_process, self::TOOL_NAME.";$volume_name");

			$process_lock_handler = @\fopen($this->core->manager->file_process, 'c');
			if(!$process_lock_handler){
				$this->core->manager->log_error("Failed open file \"{$this->core->manager->file_process}\"", $this->core->interactive);
				$this->close_locks();
				return false;
			}
			if(!\flock($process_lock_handler, LOCK_SH)){
				$this->core->manager->log_error("Another process is already running", $this->core->interactive);
				@\fclose($process_lock_handler);
				$this->close_locks();
				return false;
			}
			\array_push($this->locks, (object)[
				'path' => $this->core->manager->file_process,
				'handler' => $process_lock_handler,
			]);
			
			$this->core->echo("Load files informations from \"$database\"");
			$integrity = new VI($database, $disk, $this->core->get_system_type());
			if(\filesize($database) > $integrity->get_minimum_db_size()){
				$this->core->manager->log_error("Database \"$database\" is bigger than minimum database size, may generate slow performance");
			}
			if($this->core->is_writable($this->core->get_path("$disk/.Volume"))){
				$integrity->update_volume_info($volume_config);
			}
			$unique = [];
			try {
				$integrity->process_items(function(string $relative_path, array $file_meta) use (&$unique, &$disk, &$stats) : bool {
					if(\file_exists($this->core->manager->file_abort)){
						throw new StopLoopException();
					}
					if(!isset($unique[$file_meta[VI::INFO_CHECKSUM]])){
						$this->core->add_stats($stats, VD::STATS_FILES_UNIQUE, 1, $file_meta[VI::INFO_SIZE]);
						$unique[$file_meta[VI::INFO_CHECKSUM]] = $relative_path;
					} else {
						$this->core->add_stats($stats, VD::STATS_FILES_DUPLICATE, 1, $file_meta[VI::INFO_SIZE]);
						$original = $this->core->get_path("$disk/{$unique[$file_meta[VI::INFO_CHECKSUM]]}");
						$path_full = $this->core->get_path("$disk/$relative_path");
						$this->core->manager->log_error("Duplicate \"$path_full\" same as \"$original\"");
					}
					return true;
				});
			}
			catch(StopLoopException $e){
				$this->core->echo("Operation aborted");
			}
			$integrity->disconnect();

			$this->core->print_stats($stats);

			unset($integrity, $unique, $volume_config, $volume_name, $database, $stats);
			$this->close_locks();
		}

		if($this->core->interactive){
			$this->core->interactive_open_logs();
			$this->core->pause("Operation done, press any key to back to select volume");
		} else {
			$this->core->echo("Operation done");
		}
		return true;
	}

	/**
	 * Closes file locks.
	 * @return void
	 */
	public function close_locks() : void {
		foreach($this->locks as $lock){
			if(\is_resource($lock->handler)){
				@\fclose($lock->handler);
			}
			if(isset($lock->path)){
				$this->core->delete($lock->path);
			}
		}
		$this->locks = [];
		if(\file_exists($this->core->manager->file_abort)){
			$this->core->manager->send_log("Warning", "Abort signal detected");
		}
		$this->core->delete($this->core->manager->file_process);
		$this->core->delete($this->core->manager->file_abort);
		$this->core->manager->send_log("Info", "End operation");
		$this->core->manager->reset_curl_callback();
		$this->core->manager->memory_clean();
	}

	/**
	 * Exception handler callback.
	 * @param Throwable $e exception data
	 * @return void
	 */
	public function exception_handler(Throwable $e) : void {
		$this->core->manager->exception_handler($e);
		$this->close_locks();
	}

}
?>