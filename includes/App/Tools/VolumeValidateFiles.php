<?php

/**
 * NGC-VOLUME-MANAGER v2.8.1 - Component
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
use App\Services\VolumeService as VS;

/**
 * Class VolumeValidateFiles
 * Validates files in a volume.
 */
final class VolumeValidateFiles extends Tool {

	/**
	 * Tool id.
	 * @var int
	 */
	public const int TOOL_ID = 0x1001;

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume validate files';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-validate-files';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<volume_id> [--validate-full]';
	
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
	 * Handles CLI mode for validating files.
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
		$run_options = (object)[
			'validate_full' => false,
		];
		$arguments = $this->core->arguments;
		unset($arguments[0]);
		foreach($arguments as $argument){
			if(\str_contains($argument, "--validate-full")){
				$run_options->validate_full = true;
			}
		}
		return $this->execute($disk, $run_options);
	}

	/**
	 * Handles interactive mode for validating files.
	 * @return false Always false.
	 */
	public function interactive() : false {
		while(true){
			$disk = $this->core->manager->select_volume("Volume: ", false, true);
			if($disk === false) return false;
			$run_options = (object)[
				'validate_full' => $this->core->get_confirm("Do you want to perform a full verification (Y/N): "),
			];
			$this->execute($disk, $run_options);
			$this->core->clear(true);
			$this->core->init_logs();
			$this->core->init_logs();
		}
	}

	/**
	 * Executes the file validation operation.
	 * @param string $disk The disk path.
	 * @param object $run_options The run options.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute(string $disk, object $run_options) : bool {
		if(!\file_exists($disk)){
			$this->core->echo("Target path \"$disk\" not exists");
			if($this->core->interactive){
				$this->core->pause("Operation aborted, press any key to back to select volume");
			}
			return false;
		}
		
		$database = $this->core->get_path("$disk/{$this->core->manager->path_volume_db}");
		$volume_config = $this->core->manager->get_volume_config($disk);
		if($volume_config === false){
			$this->core->manager->log_error("Invalid volume config", $this->core->interactive);
			return false;
		}

		if(!$this->core->is_writable($this->core->get_path("$disk/.Volume"))){
			$this->core->manager->log_error("Target database is read only \"$database\"", $this->core->interactive);
			return false;
		}

		$volume_name = $volume_config->get('group_name')." > ".$volume_config->get('name');

		$this->core->manager->set_curl_callback_volume($volume_config->get('NGC_VM_CURL_CALLBACK'), self::TOOL_ID, self::TOOL_NAME, $volume_config->get('volume_id'), $volume_name);
		$this->core->manager->send_log("Info", "Start operation");

		$this->locks = [];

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

		$folders = $this->core->manager->get_folders($disk);
		if($folders === false){
			if($this->core->interactive){
				$this->core->pause("Operation aborted, press any key to back to select volume");
			} else {
				$this->core->echo("Operation aborted");
			}
			$this->close_locks();
			return false;
		}

		$lock_read_path = $this->core->get_path("$disk/{$this->core->manager->path_volume_lock}");
		$lock_read_handler = @\fopen($lock_read_path, 'c');
		if(!$lock_read_handler){
			$this->core->manager->log_error("Failed open file \"$lock_read_path\"", $this->core->interactive);
			$this->close_locks();
			return false;
		}
		if(!\flock($lock_read_handler, LOCK_EX | LOCK_NB)){
			$this->core->manager->log_error("Another process is already running on \"$database\"", $this->core->interactive);
			@\fclose($lock_read_handler);
			$this->close_locks();
			return false;
		}
		$this->core->write_log("CREATE \"$lock_read_path\"");
		\array_push($this->locks, (object)[
			'path' => $lock_read_path,
			'handler' => $lock_read_handler,
		]);
		unset($lock_read_path, $lock_read_handler);

		$files_on_source = [];
		$files_local = [];
		$files_db = [];
		$trashed_files = [];
		$quantity = 0;

		$this->core->echo("Load files informations from \"$database\"");
		$integrity = new VI($database, $disk, $this->core->get_system_type());
		if(\filesize($database) > $integrity->get_minimum_db_size()){
			$this->core->manager->log_error("Database \"$database\" is bigger than minimum database size, may generate slow performance");
		}
		$integrity->update_volume_info($volume_config);
		try {
			$integrity->process_items(function(string $relative_path, array $file_meta) use (&$files_on_source, &$integrity, &$quantity) : bool {
				if(\file_exists($this->core->manager->file_abort)){
					throw new StopLoopException();
				}
				$file_key = \hash(VD::HASH_ALGORITHM_RELATIVE_KEY, $relative_path, true);
				if(isset($files_on_source[$file_key])){
					$this->core->manager->log_error("Duplicate detected in database \"$relative_path\"");
					$integrity->delete($file_meta[VI::INFO_ID]);
					return false;
				}
				$files_on_source[$file_key] = [
					VS::FM_CHECKSUM => $file_meta[VI::INFO_CHECKSUM],
					VS::FM_VALIDATION_DATE => $file_meta[VI::INFO_VALIDATION_DATE],
					VS::FM_MODIFICATION_DATE => $file_meta[VI::INFO_MODIFICATION_DATE],
					VS::FM_MIME_TYPE => $file_meta[VI::INFO_MIME_TYPE],
				];
				$quantity++;
				return true;
			});
		}
		catch(StopLoopException $e){
			$this->core->echo("Operation aborted");
		}
		$this->core->manager->memory_clean();
		if(!\file_exists($this->core->manager->file_abort)){
			$this->core->echo("Loaded ".\number_format($quantity, 0, ".", " ")." files from database");
		}

		$options = (object)[
			'deprecation_days' => $integrity->get_deprecation_days(),
			'action_on_corrupted' => $integrity->get_action_on_corrupted(),
			'trash_clean_after_days' => $integrity->get_trash_clean_after_days(),
			'pattern_include' => $this->core->manager->get_filters($disk, 'include'),
			'pattern_exclude' => $this->core->manager->get_filters($disk, 'exclude'),
			'trash_folder' => null,
		];

		$stats = [];
		
		if($run_options->validate_full){
			$options->deprecation_days = -1;
		}

		$options->trash_folder = $integrity->get_trash_folder($disk);

		$this->core->echo("Process included folders");
		if(!\file_exists($this->core->manager->file_abort)){
			$integrity->set_last_validation_date(\date('Y-m-d H:i:s'));
			$integrity->set_last_validation_status('Ongoing');
			$status = 'Completed';
			try {
				$this->core->process_files($folders, function(string $file) use (&$options, &$stats, &$integrity, &$files_local, &$trashed_files, &$files_on_source) : bool {
					if(\file_exists($this->core->manager->file_abort)){
						throw new StopLoopException();
					}
					$size = \filesize($file);
					if(!empty($options->pattern_include)){
						if(!$this->core->matches_path_wildcard_filters($file, $options->pattern_include)){
							$this->core->add_stats($stats, VD::STATS_FILES_EXCLUDED, 1, $size);
							return false;
						}
					}
					if(!empty($options->pattern_exclude)){
						if($this->core->matches_path_wildcard_filters($file, $options->pattern_exclude)){
							$this->core->add_stats($stats, VD::STATS_FILES_EXCLUDED, 1, $size);
							return false;
						}
					}
					if($integrity->get_windows_path_restriction() && !$this->core->is_windows_safe_path($file)){
						$this->core->add_stats($stats, VD::STATS_INVALID_PATH, 1, $size);
						$this->core->manager->log_error("Invalid file path \"$file\"");
						return false;
					}
					$this->core->add_stats($stats, VD::STATS_FILES_INCLUDED, 1, $size);
					$relative_path = $integrity->container_escape($file);
					$files_local[] = $relative_path;
					$file_key = \hash(VD::HASH_ALGORITHM_RELATIVE_KEY, $relative_path, true);
					while(true){
						$hash = $files_on_source[$file_key][VS::FM_CHECKSUM] ?? null;
						$previous_file_size = $files_on_source[$file_key][VS::FM_SIZE] ?? 0;
						$update = isset($files_on_source[$file_key]);
						$modification_date = \filemtime($file);
						if(\is_null($hash)){
							$this->core->echo("Generate checksum \"$file\"");
							$this->core->write_log("Generate checksum \"$file\"");
							$hash = \strtoupper(\hash_file($integrity->get_device_hash_algorithm(), $file));
							$file_info = [
								'checksum' => $hash,
								'size' => $size,
								'modification_date' => $modification_date,
								'mime_type' => $this->core->get_mime_type($file),
								'validation_date' => \date('U'),
							];
							if($update){
								$integrity->update($relative_path, $file_info, $previous_file_size);
								$this->core->add_stats($stats, VD::STATS_CHECKSUM_UPDATED, 1, $size);
							} else {
								$integrity->insert($relative_path, $file_info);
								$this->core->add_stats($stats, VD::STATS_CHECKSUM_GENERATED, 1, $size);
							}
							$this->core->echo("Generate checksum \"$file\" done");
							$this->core->write_log("Generate checksum \"$file\" done");
							return true;
						}
						$now = \date("U");
						$changed = false;
						$date_last_check = $files_on_source[$file_key][VS::FM_VALIDATION_DATE] ?? 0;
						$diff_in_days = \round(($now - $date_last_check) / 86400);
						if($date_last_check == 0){
							$reason = 'File created';
						} elseif($modification_date > $date_last_check || $modification_date != ($files_on_source[$file_key][VS::FM_MODIFICATION_DATE] ?? 0)){
							$reason = 'File changed';
							$changed = true;
						} elseif($options->deprecation_days == -1){
							$reason = 'Full validation';
						} elseif($diff_in_days >= $options->deprecation_days){
							$reason = 'Deprecated';
						} else {
							$reason = null;
						}
						if($changed){
							$this->core->echo("Update checksum \"$file\"");
							$this->core->write_log("Update checksum \"$file\"");
							$hash = \strtoupper(\hash_file($integrity->get_device_hash_algorithm(), $file));
							$integrity->update($relative_path, [
								'checksum' => $hash,
								'size' => \filesize($file),
								'modification_date' => $modification_date,
								'mime_type' => $this->core->get_mime_type($file),
								'validation_date' => \date('U'),
							], $previous_file_size);
							$this->core->add_stats($stats, VD::STATS_CHECKSUM_UPDATED, 1, $size);
						} elseif(!\is_null($reason)){
							$this->core->echo("Validate \"$file\" reason: $reason");
							$this->core->write_log("Validate \"$file\" reason: $reason");
							$hash_file = \strtoupper(\hash_file($integrity->get_device_hash_algorithm(), $file, false));
							if($hash_file != $hash){
								$this->core->add_stats($stats, VD::STATS_VALIDATION_FAILED, 1, $size);
								$this->core->manager->log_error("Invalid file checksum \"$file\" current: \"$hash_file\" expected: \"$hash\" action: $options->action_on_corrupted");
								if($options->action_on_corrupted == 'report'){
									$integrity->update($relative_path, [
										'validation_date' => 1,
									]);
								} elseif($options->action_on_corrupted == 'update'){
									$files_on_source[$file_key][VS::FM_CHECKSUM] = null;
									continue;
								} elseif($options->action_on_corrupted == 'trash'){
									$this->core->echo("Trash \"$file\"");
									if(!\is_null($options->trash_folder)){
										$trash_path = $this->core->get_path("$options->trash_folder/$relative_path");
										if(\file_exists($trash_path)) $this->core->delete($trash_path);
										$state = $this->core->move($file, $trash_path);
									}
									if($state){
										$this->core->add_stats($stats, VD::STATS_FILES_TRASH_SUCCESS, 1, $size);
										\array_push($trashed_files, $relative_path);
									} else {
										$this->core->add_stats($stats, VD::STATS_FILES_TRASH_FAILED, 1, $size);
										$this->core->manager->log_error("Failed trash \"$file\"");
									}
									return true;
								}
							} else {
								$this->core->add_stats($stats, VD::STATS_VALIDATION_SUCCESS, 1, $size);
								$this->core->echo("Validate \"$file\" done");
								$this->core->write_log("Validate \"$file\" done");
								$integrity->update($relative_path, [
									'validation_date' => \date("U"),
								]);
							}
						}
						if(\is_null($files_on_source[$file_key][VS::FM_MIME_TYPE] ?? null)){
							$this->core->echo("Get mime type \"$file\"");
							$integrity->update($relative_path, [
								'mime_type' => $this->core->get_mime_type($file),
							]);
						}
						break;
					}
					return true;
				}, null, null, null, false, true, $integrity->get_follow_symlinks());
			}
			catch(StopLoopException $e){
				$this->core->echo("Operation aborted");
				$status = 'Abort';
			}
			$integrity->set_last_validation_date(\date('Y-m-d H:i:s'));
			$integrity->set_last_validation_status($status);
		}

		unset($files_on_source, $status, $folders);
		$this->core->manager->memory_clean();

		if(!\file_exists($this->core->manager->file_abort) && $options->trash_clean_after_days > 0){
			$this->core->echo("Cleanup trash folder");
			$results = $this->core->cleanup_trash_folder($disk, $options->trash_clean_after_days);
			$this->core->add_stats($stats, VD::STATS_FILES_DELETE_SUCCESS, $results->quantity, $results->bytes);
			unset($results);
		}

		$quantity = 0;
		if(!\file_exists($this->core->manager->file_abort)){
			try {
				$this->core->echo("Load files path from \"$database\"");
				$integrity->process_items(function(string $relative_path, array $file_meta) use (&$files_db, &$quantity) : bool {
					if(\file_exists($this->core->manager->file_abort)){
						throw new StopLoopException();
					}
					$files_db[] = $relative_path;
					$quantity++;
					return true;
				});
			}
			catch(StopLoopException $e){
				$this->core->echo("Operation aborted");
			}
			$this->core->manager->memory_clean();
		}
		if(!\file_exists($this->core->manager->file_abort)){
			$this->core->echo("Loaded ".\number_format($quantity, 0, ".", " ")." files from database");
		}

		if(!\file_exists($this->core->manager->file_abort)){
			$this->core->echo("Clean integrity");
			$integrity->unset($trashed_files);

			$items = \array_diff($files_db, $files_local);
			$integrity->unset($items);
			foreach($items as $item){
				$this->core->echo("Remove hash \"$item\"");
			}
			unset($items, $item);
		}
		unset($trashed_files, $files_db, $files_local);
		$this->core->manager->memory_clean();

		if(!\file_exists($this->core->manager->file_abort)){
			$this->core->echo("Defragment integrity");
			$integrity->defragment();
		}
		$integrity->disconnect();

		$this->core->print_stats($stats);

		unset($integrity, $database, $volume_config, $volume_name, $run_options, $stats, $data_table);

		$this->close_locks();
		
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