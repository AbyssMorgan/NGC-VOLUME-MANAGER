<?php

/**
 * NGC-VOLUME-MANAGER v2.8.2 - Component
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
use NGC\Core\IniFile;
use App\Services\VolumeDictionary as VD;
use App\Services\VolumeIntegrity as VI;
use App\Services\VolumeService as VS;

/**
 * Class BackupCompact
 * Compacts backup data by removing duplicates and optimizing storage.
 */
final class BackupCompact extends Tool {

	/**
	 * Tool id.
	 * @var int
	 */
	public const int TOOL_ID = 0x2002;

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Backup compact';

	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--backup-compact';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<backup_name>';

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
	 * Handles CLI mode for compacting backup.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		if(!isset($this->core->arguments[0])){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}
		$backup_name = $this->core->arguments[0] ?? '';
		$ini_file = $this->core->get_path("{$this->core->path_config_backup}/$backup_name.ini");
		if(!\file_exists($ini_file)){
			$this->core->echo("File \"$ini_file\" not exists");
			return false;
		}
		$ini = new IniFile($ini_file);
		if(!$this->core->manager->validate_backup_config($ini_file, $ini)) return false;
		return $this->execute($ini);
	}
	
	/**
	 * Handles interactive mode for compacting backup.
	 * @return false Always false.
	 */
	public function interactive() : false {
		while(true){
			$ini = $this->core->manager->select_backup("Profile: ", false);
			if($ini === false) return false;
			if(!$this->core->get_confirm("Start operation (Y/N): ")) return false;
			$this->execute($ini);
			$this->core->clear(true);
			$this->core->init_logs();
		}
	}

	/**
	 * Executes the compact backup operation.
	 * @param IniFile $ini The backup configuration.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute(IniFile $ini) : bool {
		$volume_info_path = $this->core->manager->get_volume_info_path();
		if(!\file_exists($volume_info_path)){
			$this->core->manager->log_error("Folder \"$volume_info_path\" not exists", $this->core->interactive);
			return false;
		}

		$volumes = [];
		foreach($this->core->manager->get_volumes(true) as $volume_id => $volume_data){
			$internal_id = $this->core->manager->get_volume_internal_id($volume_id);
			$volumes[$internal_id] = $volume_data;
		}
		unset($volume_id, $volume_data, $internal_id);

		$this->core->echo("Load profile: ".$ini->get('NGC_VM_BACKUP_NAME'));

		$hash_algorithm = null;
		$devices = (object)[
			'destination' => [],
		];

		$this->core->manager->set_curl_callback_backup($ini->get('NGC_VM_CURL_CALLBACK'), self::TOOL_ID, self::TOOL_NAME, $ini->get('NGC_VM_BACKUP_NAME'));
		$this->core->manager->send_log("Info", "Start operation");

		$this->locks = [];

		$this->core->write_log("CREATE \"{$this->core->manager->file_process}\"");
		\file_put_contents($this->core->manager->file_process, self::TOOL_NAME.";".$ini->get('NGC_VM_BACKUP_NAME'));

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

		$volume_ids = \explode(";", $ini->get('NGC_VM_DESTINATION'));
		foreach($volume_ids as $volume_id){
			if(empty($volume_id)) continue;
			$internal_id = $this->core->manager->get_volume_internal_id($volume_id);
			if(!isset($volumes[$internal_id])) continue;
			if(!$this->core->manager->validate_volume_config($volumes[$internal_id]->path, $volumes[$internal_id]->config)){
				$this->core->manager->log_error("Invalid volume config", $this->core->interactive);
				$this->close_locks();
				return false;
			}
			$lock_write_path = $this->core->get_path("{$volumes[$internal_id]->path}/{$this->core->manager->path_volume_lock}");
			$lock_write_handler = @\fopen($lock_write_path, 'c');
			if(!$lock_write_handler){
				$this->core->manager->log_error("Failed open file \"$lock_write_path\"", $this->core->interactive);
				$this->close_locks();
				return false;
			}
			if(!\flock($lock_write_handler, LOCK_EX | LOCK_NB)){
				$database = $this->core->get_path("{$volumes[$internal_id]->path}/{$this->core->manager->path_volume_db}");
				$this->core->manager->log_error("Another process is already running on \"$database\"", $this->core->interactive);
				unset($database);
				@\fclose($lock_write_handler);
				$this->close_locks();
				return false;
			}
			$this->core->write_log("CREATE \"$lock_write_path\"");
			\array_push($this->locks, (object)[
				'path' => $lock_write_path,
				'handler' => $lock_write_handler,
			]);
			
			\array_push($devices->destination, (object)[
				'internal_id' => $internal_id,
				'volume_id' => $volume_id,
				'path' => $volumes[$internal_id]->path,
			]);
		}
		unset($volume_ids, $volume_id, $internal_id);

		if(\count($devices->destination) < 2){
			$this->core->manager->log_error("You need at least 2 volumes mounted", $this->core->interactive);
			$this->close_locks();
			return false;
		}

		$allocation_mounted_disks = $devices->destination;
		if(\count($allocation_mounted_disks) > 0){
			\array_pop($allocation_mounted_disks);
		}

		$allocation_disks = [];
		foreach($allocation_mounted_disks as $allocation_mounted_disk){
			$space = \disk_free_space($allocation_mounted_disk->path);
			if($space > 0){
				$allocation_disks[] = $allocation_mounted_disk;
			}
		}
		unset($allocation_mounted_disks, $allocation_mounted_disk);

		if(\count($allocation_disks) < 1){
			$this->core->manager->log_error("No free space disks in pool for compact backup", $this->core->interactive);
		}

		$mirror_mode = $ini->get('NGC_VM_MIRROR_MODE');
		$backup_max_allocation = $ini->get('NGC_VM_MAX_ALLOCATION_SIZE');
		$files_on_destination = [];
		$data_size_destination = 0;
		$integrity_db = [];
		$trash_folder = [];
		$trashed_files = [];
		$stats = [];
		$volume_config = [];

		$this->core->echo();
		$this->core->echo("Check destination cache");
		foreach($devices->destination as $destination){
			if(\is_null($destination->path)){
				$db_cache = $this->core->get_path("$volume_info_path/{$destination->volume_id}.db");
				if(!\file_exists($db_cache)){
					$this->core->manager->log_error("Missing integrity cache for $destination->volume_id", $this->core->interactive);
					$this->close_locks();
					return false;
				}
			}
		}
		unset($destination);

		$this->core->echo();
		$this->core->echo("Load files on destination");
		$devices->destination = \array_reverse($devices->destination);
		foreach($devices->destination as $destination){
			$db_cache = $this->core->get_path("$volume_info_path/{$destination->volume_id}.db");
			$db_lock = $this->core->get_path("$volume_info_path/{$destination->volume_id}.lock");
			$cache_is_master = \file_exists($db_lock) && \file_exists($db_cache);
			if(!\is_null($destination->path)){
				$volume_config[$destination->internal_id] = $this->core->manager->get_volume_config($destination->path);
				if($volume_config[$destination->internal_id] === false){
					$this->core->manager->log_error("Invalid volume config", $this->core->interactive);
					$this->close_locks();
					return false;
				}
				$db_real = $this->core->get_path("$destination->path/{$this->core->manager->path_volume_db}");
				if(\file_exists($db_real)){
					$hash_real = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_real);
				} else {
					$hash_real = '#1';
				}
				if(\file_exists($db_cache)){
					$hash_cache = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_cache);
				} else {
					$hash_cache = '#2';
				}
				if($hash_real != $hash_cache){
					if($cache_is_master){
						$this->core->echo("Copy \"$db_cache\" to \"$db_real\"");
						if(!$this->core->acopy_ssd($db_cache, $db_real)){
							$this->core->manager->log_error("Failed copy \"$db_cache\" to \"$db_real\"", $this->core->interactive);
							$this->close_locks();
							return false;
						}
					} else {
						$this->core->echo("Copy \"$db_real\" to \"$db_cache\"");
						if(!$this->core->acopy_ssd($db_real, $db_cache)){
							$this->core->manager->log_error("Failed copy \"$db_real\" to \"$db_cache\"", $this->core->interactive);
							$this->close_locks();
							return false;
						}
					}
				}
				unset($hash_real, $hash_cache);
			}

			$integrity_db[$destination->internal_id] = new VI($db_cache, $destination->path ?? '', $this->core->get_system_type());
			if(\filesize($db_cache) > $integrity_db[$destination->internal_id]->get_minimum_db_size()){
				$this->core->manager->log_error("Database \"{$db_cache}\" is bigger than minimum database size, may generate slow performance");
			}
			if(isset($volume_config[$destination->internal_id])){
				$integrity_db[$destination->internal_id]->update_volume_info($volume_config[$destination->internal_id]);
			}
			if(\is_null($hash_algorithm)){
				$hash_algorithm = $integrity_db[$destination->internal_id]->get_device_hash_algorithm();
				$hash_length = VD::$device_hash_length[$hash_algorithm];
			} elseif($hash_algorithm != $integrity_db[$destination->internal_id]->get_device_hash_algorithm()){
				$this->core->manager->log_error("Device hash algorithm on all devices must be same");
				$this->core->manager->log_error("First detected is \"{$hash_algorithm}\"");
				$this->core->manager->log_error("Check: ".$integrity_db[$destination->internal_id]->get_volume_group()." > ".$integrity_db[$destination->internal_id]->get_volume_name(), $this->core->interactive);
				$this->close_locks();
				return false;
			}
			$trash_folder[$destination->internal_id] = $integrity_db[$destination->internal_id]->get_trash_folder($destination->path);

			$temp = new IniFile($db_lock);
			$temp->update(['SYNC_START' => \date('Y-m-d h:i:s')], true);
			$temp->close();
			unset($temp);
			$integrity_db[$destination->internal_id]->process_items(function(string $relative_path, array $file_meta) use (&$files_on_destination, &$data_size_destination, &$destination, &$mirror_mode) : bool {
				if($mirror_mode){
					$file_key = \hex2bin($file_meta[VI::INFO_CHECKSUM]).\hash(VD::HASH_ALGORITHM_RELATIVE_KEY, $relative_path, true);
				} else {
					$file_key = \hex2bin($file_meta[VI::INFO_CHECKSUM]);
				}
				if(isset($files_on_destination[$file_key])){
					$this->core->echo("Duplicate detected on destination \"{$file_meta[VI::INFO_CHECKSUM]}\" <$destination->volume_id> \"$relative_path\"");
					return false;
				}
				$files_on_destination[$file_key] = [
					VS::FM_INTERNAL_ID => $destination->internal_id,
					VS::FM_HAS_FILE => isset($destination->path),
					VS::FM_PATH => $relative_path,
					VS::FM_SIZE => $file_meta[VI::INFO_SIZE],
					VS::FM_MODIFICATION_DATE => $file_meta[VI::INFO_MODIFICATION_DATE],
					VS::FM_MIME_TYPE => $file_meta[VI::INFO_MIME_TYPE],
				];
				$data_size_destination += $file_meta[VI::INFO_SIZE];
				return true;
			});

			if(!\is_null($destination->path) && $integrity_db[$destination->internal_id]->get_trash_clean_after_days() > 0){
				$this->core->echo("Cleanup trash folder \"$destination->path\"");
				$results = $this->core->cleanup_trash_folder($destination->path, $integrity_db[$destination->internal_id]->get_trash_clean_after_days());
				$this->core->add_stats($stats, VD::STATS_FILES_DELETE_SUCCESS, $results->quantity, $results->bytes);
				unset($results);
			}
		}
		unset($destination);
		$this->core->manager->memory_clean();

		if(!\is_null($backup_max_allocation) && $backup_max_allocation > 0 && $data_size_destination > $backup_max_allocation){
			$this->core->manager->log_error("The sum of the destination file sizes exceeds the allowed limit: ".$this->core->format_bytes($backup_max_allocation, 2, false), $this->core->interactive);
			$this->close_locks();
			return false;
		}

		$this->core->echo();
		$this->core->echo("Compact data");
		foreach($files_on_destination as $file_key => $file_data){
			if(\file_exists($this->core->manager->file_abort)){
				$this->core->echo("Operation aborted");
				break;
			}
			$loop = (object)[];
			$loop->internal_id = $file_data[VS::FM_INTERNAL_ID];
			if($mirror_mode){
				$loop->file_checksum = \strtoupper(\bin2hex(\substr($file_key, 0, $hash_length)));
			} else {
				$loop->file_checksum = \strtoupper(\bin2hex($file_key));
			}
			$loop->dest = $this->core->manager->allocate($allocation_disks, $file_data[VS::FM_SIZE], $integrity_db, $this->core->manager->get_volume_id($loop->internal_id));
			if(\is_null($loop->dest)) continue;
			$this->core->add_stats($stats, VD::STATS_FILES_INCLUDED, 1, $file_data[VS::FM_SIZE]);
			$loop->temp_name = $this->core->get_path("{$loop->dest->path}/.Temp/{$loop->file_checksum}.tmp");
			$loop->final_name = $this->core->get_path("{$loop->dest->path}/{$file_data[VS::FM_PATH]}");
			$loop->file_path = $this->core->get_path("{$volumes[$loop->internal_id]->path}/{$file_data[VS::FM_PATH]}");
			$loop->dest_internal_id = $this->core->manager->get_volume_internal_id($loop->dest->volume_id);
			if(\file_exists($loop->temp_name)){
				if(!$this->core->delete($loop->temp_name)){
					$this->core->add_stats($stats, VD::STATS_FILES_DELETE_FAILED, 1, $file_data[VS::FM_SIZE]);
					$this->core->manager->log_error("Failed delete \"$loop->temp_name\"");
					continue;
				} else {
					$this->core->add_stats($stats, VD::STATS_FILES_DELETE_SUCCESS, 1, $file_data[VS::FM_SIZE]);
				}
			}
			if(!\file_exists($loop->file_path)){
				$this->core->add_stats($stats, VD::STATS_FILES_COPY_FAILED, 1, $file_data[VS::FM_SIZE]);
				$this->core->manager->log_error("Failed copy \"$loop->file_path\" to \"$loop->temp_name\" input not exists");
				$this->core->echo();
				continue;
			}
			$this->core->echo("Copy \"$loop->file_path\" to \"$loop->temp_name\"");
			if(!$this->core->acopy($loop->file_path, $loop->temp_name)){
				$this->core->add_stats($stats, VD::STATS_FILES_COPY_FAILED, 1, $file_data[VS::FM_SIZE]);
				$this->core->manager->log_error("Failed copy \"$loop->file_path\" to \"$loop->temp_name\" output not exists");
				$this->core->echo();
				continue;
			}
			for($i = 0; $i < 5; $i++){
				if(\filemtime($loop->temp_name) === $file_data[VS::FM_MODIFICATION_DATE]) break 1;
				$this->core->echo("Update modification date \"$loop->temp_name\"");
				if(!\touch($loop->temp_name, $file_data[VS::FM_MODIFICATION_DATE])){
					\usleep(500);
				}
			}
			if(\filemtime($loop->temp_name) !== $file_data[VS::FM_MODIFICATION_DATE]){
				$this->core->delete($loop->temp_name);
				$this->core->add_stats($stats, VD::STATS_FILES_COPY_FAILED, 1, $file_data[VS::FM_SIZE]);
				$this->core->manager->log_error("Failed copy \"$loop->file_path\" to \"$loop->temp_name\" invalid modification date");
				$this->core->echo();
				continue;
			}
			$this->core->echo("Validate \"$loop->temp_name\"");
			$loop->hash = \strtoupper(\hash_file($hash_algorithm, $loop->temp_name));
			if($loop->hash != $loop->file_checksum){
				$this->core->delete($loop->temp_name);
				$this->core->add_stats($stats, VD::STATS_FILES_COPY_FAILED, 1, $file_data[VS::FM_SIZE]);
				$this->core->manager->log_error("Failed copy \"$loop->file_path\" to \"$loop->temp_name\" invalid checksum: \"$loop->hash\" not equal to \"$loop->file_checksum\"");
				$this->core->echo();
				continue;
			}
			if(\file_exists($loop->final_name)){
				$loop->previous_file_size = \filesize($loop->final_name);
				$this->core->echo("Delete \"$loop->final_name\"");
				if(!$this->core->delete($loop->final_name)){
					$this->core->add_stats($stats, VD::STATS_FILES_DELETE_FAILED, 1, $file_data[VS::FM_SIZE]);
					$this->core->manager->log_error("Failed delete \"$loop->final_name\"");
					$this->core->echo();
					continue;
				} else {
					$this->core->add_stats($stats, VD::STATS_FILES_DELETE_SUCCESS, 1, $file_data[VS::FM_SIZE]);
				}
				$loop->update = true;
			} else {
				$loop->update = false;
			}
			$this->core->echo("Move \"$loop->temp_name\" to \"$loop->final_name\"");
			if(!$this->core->move($loop->temp_name, $loop->final_name)){
				$this->core->add_stats($stats, VD::STATS_FILES_MOVE_FAILED, 1, $file_data[VS::FM_SIZE]);
				$this->core->manager->log_error("Failed move \"$loop->temp_name\" to \"$loop->final_name\"");
				continue;
			}
			$this->core->add_stats($stats, VD::STATS_FILES_MOVE_SUCCESS, 1, $file_data[VS::FM_SIZE]);
			$loop->file_info = [
				'checksum' => $loop->file_checksum,
				'size' => $file_data[VS::FM_SIZE],
				'modification_date' => $file_data[VS::FM_MODIFICATION_DATE],
				'mime_type' => $file_data[VS::FM_MIME_TYPE],
				'validation_date' => \date('U'),
			];
			if($loop->update){
				$integrity_db[$loop->dest_internal_id]->update($file_data[VS::FM_PATH], $loop->file_info, $loop->previous_file_size);
			} else {
				$integrity_db[$loop->dest_internal_id]->insert($file_data[VS::FM_PATH], $loop->file_info);
			}
			$this->core->echo("Trash \"$loop->file_path\"");
			if(!\is_null($trash_folder[$loop->internal_id])){
				$loop->trash_path = $this->core->get_path("{$trash_folder[$loop->internal_id]}/{$file_data[VS::FM_PATH]}");
				if(\file_exists($loop->trash_path)) $this->core->delete($loop->trash_path);
				$loop->state = $this->core->move($loop->file_path, $loop->trash_path);
			}
			if($loop->state){
				if(isset($integrity_db[$loop->internal_id])){
					$this->core->add_stats($stats, VD::STATS_FILES_TRASH_SUCCESS, 1, $file_data[VS::FM_SIZE]);
					$trashed_files[$loop->internal_id] ??= [];
					\array_push($trashed_files[$loop->internal_id], $file_data[VS::FM_PATH]);
				}
			} else {
				$this->core->add_stats($stats, VD::STATS_FILES_TRASH_FAILED, 1, $file_data[VS::FM_SIZE]);
				$this->core->manager->log_error("Failed trash \"$loop->file_path\"");
			}
			$this->core->echo();
			unset($loop, $file_key, $file_data);
		}
		unset($files_on_destination, $allocation_disks, $trash_folder);
		$this->core->manager->memory_clean();

		if(!\file_exists($this->core->manager->file_abort) && $ini->get('NGC_VM_CLEAR_EMPTY_FOLDERS')){
			$this->core->echo("Remove empty folders");
			foreach($devices->destination as $destination){
				if(\file_exists($this->core->manager->file_abort)){
					$this->core->echo("Operation aborted");
					break;
				}
				if(\is_null($destination->path)) continue;
				$folders = $this->core->manager->get_folders($destination->path);
				if($folders === false){
					if($this->core->interactive){
						$this->core->pause("Operation aborted, press any key to back to select backup");
					} else {
						$this->core->echo("Operation aborted");
					}
					$this->close_locks();
					return false;
				}
				foreach($folders as $folder){
					if(\file_exists($this->core->manager->file_abort)){
						$this->core->echo("Operation aborted");
						break 2;
					}
					$this->core->rmdir_empty($folder);
				}
			}
			unset($destination);
		}

		$this->core->echo();
		$this->core->echo("Clean integrity");
		foreach($trashed_files as $internal_id => $files){
			$integrity_db[$internal_id]->unset($files);
		}
		unset($trashed_files, $files, $internal_id);

		$this->core->echo();
		$this->core->echo("Update cache");
		foreach($integrity_db as $internal_id => $integrity){
			$integrity_db[$internal_id]->disconnect();
		}
		unset($integrity_db);
		foreach($devices->destination as $destination){
			$db_cache = $this->core->get_path("$volume_info_path/{$destination->volume_id}.db");
			$db_lock = $this->core->get_path("$volume_info_path/{$destination->volume_id}.lock");
			if(!\is_null($destination->path)){
				$db_real = $this->core->get_path("$destination->path/{$this->core->manager->path_volume_db}");
				if(\file_exists($db_real)){
					$hash_real = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_real);
				} else {
					$hash_real = '#1';
				}
				if(\file_exists($db_cache)){
					$hash_cache = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_cache);
				} else {
					$hash_cache = '#2';
				}
				if($hash_real != $hash_cache){
					$this->core->echo("Copy \"$db_cache\" to \"$db_real\"");
					if(!$this->core->acopy_ssd($db_cache, $db_real)){
						$this->core->manager->log_error("Failed copy \"$db_cache\" to \"$db_real\"");
					} else {
						$this->core->delete($db_lock);
					}
				} else {
					$this->core->delete($db_lock);
				}
				unset($hash_real, $hash_cache);
			} else {
				$this->core->delete($db_lock);
			}
		}

		$this->core->print_stats($stats);

		unset($destination, $volume_info_path, $devices, $stats, $volume_config, $hash_algorithm, $hash_length);

		$this->close_locks();

		if($this->core->interactive){
			$this->core->interactive_open_logs();
			$this->core->pause("Operation done, press any key to back to select backup");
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