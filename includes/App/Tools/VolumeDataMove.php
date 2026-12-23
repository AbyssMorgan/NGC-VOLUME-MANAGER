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
use NGC\Core\StopLoopException;
use App\Services\VolumeDictionary as VD;
use App\Services\VolumeIntegrity as VI;

/**
 * Class VolumeDataMove
 * Moves data between volumes.
 */
final class VolumeDataMove extends Tool {

	/**
	 * Tool id.
	 * @var int
	 */
	public const int TOOL_ID = 0x1004;

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume data move';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-data-move';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<source_volume_id> <destination_volume_id> [--include <file>] [--exclude <file>]';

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
	 * Handles CLI mode for moving data.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		if(!isset($this->core->arguments[0]) || !isset($this->core->arguments[1])){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}

		$source_volume_id = $this->core->arguments[0];
		$path_source = $this->core->manager->get_path_by_volume_id($source_volume_id);
		if(\is_null($path_source)){
			$this->core->echo("Volume \"$source_volume_id\" not found");
			return false;
		}

		$destination_volume_id = $this->core->arguments[1];
		$path_destination = $this->core->manager->get_path_by_volume_id($destination_volume_id);
		if(\is_null($path_destination)){
			$this->core->echo("Volume \"$destination_volume_id\" not found");
			return false;
		}

		if($path_source === $path_destination){
			$this->core->echo("The source disk must be different from the destination disk");
			return false;
		}

		$run_options = (object)[
			'use_custom_include' => false,
			'use_custom_exclude' => false,
			'include_file' => null,
			'exclude_file' => null,
		];

		$args = $this->core->arguments;
		for($i = 2; $i < \count($args); $i++){
			$arg = $args[$i];
			if($arg === '--include' && isset($args[$i + 1])){
				$include_file = $args[$i + 1];
				if(\file_exists($include_file)){
					$run_options->use_custom_include = true;
					$run_options->include_file = $include_file;
				} else {
					$this->core->echo("Include file \"$include_file\" does not exist");
					return false;
				}
				$i++;
			} elseif($arg === '--exclude' && isset($args[$i + 1])){
				$exclude_file = $args[$i + 1];
				if(\file_exists($exclude_file)){
					$run_options->use_custom_exclude = true;
					$run_options->exclude_file = $exclude_file;
				} else {
					$this->core->echo("Exclude file \"$exclude_file\" does not exist");
					return false;
				}
				$i++;
			}
		}
		
		return $this->execute($path_source, $path_destination, $run_options);
	}
	
	/**
	 * Handles interactive mode for moving data.
	 * @return bool True if successful, false otherwise.
	 */
	public function interactive() : bool {
		$path_source = $this->core->manager->select_volume("Source: ", true, true);
		if($path_source === false) return false;

		$path_destination = $this->core->manager->select_volume("Destination: ", true, true, $path_source);
		if($path_destination === false) return false;

		$run_options = (object)[
			'use_custom_include' => $this->core->get_confirm("Use custom include.lst file (Y/N): "),
			'use_custom_exclude' => $this->core->get_confirm("Use custom exclude.lst file (Y/N): "),
			'include_file' => null,
			'exclude_file' => null,
		];

		if($run_options->use_custom_include){
			$run_options->include_file = $this->core->get_input_file("Include file: ", true);
			if($run_options->include_file === false) return false;
		}
		if($run_options->use_custom_exclude){
			$run_options->exclude_file = $this->core->get_input_file("Exclude file: ", true);
			if($run_options->exclude_file === false) return false;
		}

		if(!$this->core->get_confirm("Start operation (Y/N): ")) return false;

		return $this->execute($path_source, $path_destination, $run_options);
	}

	/**
	 * Executes the data move operation.
	 * @param string $path_source The source volume path.
	 * @param string $path_destination The destination volume path.
	 * @param object $run_options The run options.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute(string $path_source, string $path_destination, object $run_options) : bool {
		$volume_info_path = $this->core->manager->get_volume_info_path();
		if(!\file_exists($volume_info_path)){
			$this->core->manager->log_error("Folder \"$volume_info_path\" not exists", $this->core->interactive);
			return false;
		}

		$options = (object)[];
		$integrity_db = (object)[];
		$stats = [];

		if($run_options->use_custom_include){
			$options->pattern_include = \file($run_options->include_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		} else {
			$options->pattern_include = $this->core->manager->get_filters($path_source, 'include');
		}

		if($run_options->use_custom_exclude){
			$options->pattern_exclude = \file($run_options->exclude_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		} else {
			$options->pattern_exclude = $this->core->manager->get_filters($path_source, 'exclude');
		}

		$this->core->echo();
		$this->core->echo("Check integrity cache");
		$volume_config = (object)[
			'source' => $this->core->manager->get_volume_config($path_source),
			'destination' => $this->core->manager->get_volume_config($path_destination),
		];
		if($volume_config->source === false){
			$this->core->manager->log_error("Invalid volume config", $this->core->interactive);
			return false;
		}
		if($volume_config->destination === false){
			$this->core->manager->log_error("Invalid volume config", $this->core->interactive);
			return false;
		}
		$volume_id = (object)[
			'source' => $volume_config->source->get('volume_id'),
			'destination' => $volume_config->destination->get('volume_id'),
		];

		$vol_s = $volume_config->source->get('group_name')." > ".$volume_config->source->get('name');
		$vol_d = $volume_config->destination->get('group_name')." > ".$volume_config->destination->get('name');

		$this->core->manager->set_curl_callback_volume($volume_config->source->get('NGC_VM_CURL_CALLBACK'), self::TOOL_ID, self::TOOL_NAME, $volume_id->source, $vol_s);
		$this->core->manager->send_log("Info", "Start operation");

		$this->locks = [];

		$this->core->write_log("CREATE \"{$this->core->manager->file_process}\"");
		\file_put_contents($this->core->manager->file_process, self::TOOL_NAME.";$vol_s >> $vol_d");
		unset($vol_s, $vol_d);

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
		
		$db_path = (object)[
			'source' => (object)[
				'cache' => $this->core->get_path("$volume_info_path/$volume_id->source.db"),
				'lock' => $this->core->get_path("$volume_info_path/$volume_id->source.lock"),
				'real' => $this->core->get_path("$path_source/{$this->core->manager->path_volume_db}"),
			],
			'destination' => (object)[
				'cache' => $this->core->get_path("$volume_info_path/$volume_id->destination.db"),
				'lock' => $this->core->get_path("$volume_info_path/$volume_id->destination.lock"),
				'real' => $this->core->get_path("$path_destination/{$this->core->manager->path_volume_db}"),
			],
		];

		$lock_read_path = $this->core->get_path("$path_source/{$this->core->manager->path_volume_lock}");
		$lock_read_handler = @\fopen($lock_read_path, 'c');
		if(!$lock_read_handler){
			$this->core->manager->log_error("Failed open file \"$lock_read_path\"", $this->core->interactive);
			$this->close_locks();
			return false;
		}
		if(!\flock($lock_read_handler, LOCK_EX | LOCK_NB)){
			$database = $this->core->get_path("$path_source/{$this->core->manager->path_volume_db}");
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

		$lock_write_path = $this->core->get_path("$path_destination/{$this->core->manager->path_volume_lock}");
		$lock_write_handler = @\fopen($lock_write_path, 'c');
		if(!$lock_write_handler){
			$this->core->manager->log_error("Failed open file \"$lock_write_path\"", $this->core->interactive);
			$this->close_locks();
			return false;
		}
		if(!\flock($lock_write_handler, LOCK_EX | LOCK_NB)){
			$database = $this->core->get_path("$path_destination/{$this->core->manager->path_volume_db}");
			$this->core->manager->log_error("Another process is already running on \"$database\"", $this->core->interactive);
			@\fclose($lock_write_handler);
			$this->close_locks();
			return false;
		}
		$this->core->write_log("CREATE \"$lock_write_path\"");
		\array_push($this->locks, (object)[
			'path' => $lock_write_path,
			'handler' => $lock_write_handler,
		]);

		if(\file_exists($db_path->source->real)){
			$hash_real = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_path->source->real);
		} else {
			$hash_real = '#1';
		}
		if(\file_exists($db_path->source->cache)){
			$hash_cache = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_path->source->cache);
		} else {
			$hash_cache = '#2';
		}
		if($hash_real != $hash_cache){
			if(\file_exists($db_path->source->lock) && \file_exists($db_path->source->cache)){
				$this->core->echo("Copy \"{$db_path->source->cache}\" to \"{$db_path->source->real}\"");
				if(!$this->core->acopy_ssd($db_path->source->cache, $db_path->source->real)){
					$this->core->manager->log_error("Failed copy \"{$db_path->source->cache}\" to \"{$db_path->source->real}\"", $this->core->interactive);
					$this->close_locks();
					return false;
				}
			} else {
				$this->core->echo("Copy \"{$db_path->source->real}\" to \"{$db_path->source->cache}\"");
				if(!$this->core->acopy_ssd($db_path->source->real, $db_path->source->cache)){
					$this->core->manager->log_error("Failed copy \"{$db_path->source->real}\" to \"{$db_path->source->cache}\"", $this->core->interactive);
					$this->close_locks();
					return false;
				}
			}
		}
		unset($hash_real, $hash_cache);

		if(\file_exists($db_path->destination->real)){
			$hash_real = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_path->destination->real);
		} else {
			$hash_real = '#1';
		}
		if(\file_exists($db_path->destination->cache)){
			$hash_cache = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_path->destination->cache);
		} else {
			$hash_cache = '#2';
		}
		if($hash_real != $hash_cache){
			if(\file_exists($db_path->destination->lock) && \file_exists($db_path->destination->cache)){
				$this->core->echo("Copy \"{$db_path->destination->cache}\" to \"{$db_path->destination->real}\"");
				if(!$this->core->acopy_ssd($db_path->destination->cache, $db_path->destination->real)){
					$this->core->manager->log_error("Failed copy \"{$db_path->destination->cache}\" to \"{$db_path->destination->real}\"", $this->core->interactive);
					$this->close_locks();
					return false;
				}
			} else {
				$this->core->echo("Copy \"{$db_path->destination->real}\" to \"{$db_path->destination->cache}\"");
				if(!$this->core->acopy_ssd($db_path->destination->real, $db_path->destination->cache)){
					$this->core->manager->log_error("Failed copy \"{$db_path->destination->real}\" to \"{$db_path->destination->cache}\"", $this->core->interactive);
					$this->close_locks();
					return false;
				}
			}
		}
		unset($hash_real, $hash_cache);

		$this->core->echo();
		$this->core->echo("Load files on source");
		$integrity_db->source = new VI($db_path->source->cache, $path_source, $this->core->get_system_type());
		if(\filesize($db_path->source->cache) > $integrity_db->source->get_minimum_db_size()){
			$this->core->manager->log_error("Database \"{$db_path->source->cache}\" is bigger than minimum database size, may generate slow performance");
		}
		$integrity_db->source->update_volume_info($volume_config->source);

		$this->core->echo();
		$this->core->echo("Load files on destination");
		$integrity_db->destination = new VI($db_path->destination->cache, $path_destination, $this->core->get_system_type());
		if(\filesize($db_path->destination->cache) > $integrity_db->destination->get_minimum_db_size()){
			$this->core->manager->log_error("Database \"{$db_path->destination->cache}\" is bigger than minimum database size, may generate slow performance");
		}
		$integrity_db->destination->update_volume_info($volume_config->destination);

		if($integrity_db->source->get_device_hash_algorithm() != $integrity_db->destination->get_device_hash_algorithm()){
			$this->core->manager->log_error("Device hash algorithm on source \"{$integrity_db->source->get_device_hash_algorithm()}\" must be same as destination \"{$integrity_db->destination->get_device_hash_algorithm()}\"", $this->core->interactive);
			$this->close_locks();
			return false;
		}

		$temp = new IniFile($db_path->source->lock);
		$temp->update(['SYNC_START' => \date('Y-m-d h:i:s')], true);
		$temp->close();
		unset($temp);

		$temp = new IniFile($db_path->destination->lock);
		$temp->update(['SYNC_START' => \date('Y-m-d h:i:s')], true);
		$temp->close();
		unset($temp);

		if($integrity_db->destination->get_trash_clean_after_days() > 0){
			$this->core->echo("Cleanup trash folder \"$path_destination\"");
			$results = $this->core->cleanup_trash_folder($path_destination, $integrity_db->destination->get_trash_clean_after_days());
			$this->core->add_stats($stats, VD::STATS_FILES_DELETE_SUCCESS, $results->quantity, $results->bytes);
			unset($results);
		}

		$trash_folder = $integrity_db->source->get_trash_folder($path_source);

		$trashed_files = [];

		$this->core->echo();
		$this->core->echo("Move data from source to destination");
		try {
			$integrity_db->source->process_items(function(string $relative_path, array $file_meta) use (&$trashed_files, &$integrity_db, &$trash_folder, &$path_source, &$path_destination, &$options, &$stats) : bool {
				if(\file_exists($this->core->manager->file_abort)){
					throw new StopLoopException();
				}
				$input = $this->core->get_path("$path_source/$relative_path");
				$output = $this->core->get_path("$path_destination/$relative_path");
				if(!empty($options->pattern_include)){
					if(!$this->core->matches_path_wildcard_filters($input, $options->pattern_include)){
						$this->core->add_stats($stats, VD::STATS_FILES_EXCLUDED, 1, $file_meta[VI::INFO_SIZE]);
						return false;
					}
				}
				if(!empty($options->pattern_exclude)){
					if($this->core->matches_path_wildcard_filters($input, $options->pattern_exclude)){
						$this->core->add_stats($stats, VD::STATS_FILES_EXCLUDED, 1, $file_meta[VI::INFO_SIZE]);
						return false;
					}
				}
				$this->core->add_stats($stats, VD::STATS_FILES_INCLUDED, 1, $file_meta[VI::INFO_SIZE]);
				if(\file_exists($output)){
					$this->core->add_stats($stats, VD::STATS_FILES_MOVE_FAILED, 1, $file_meta[VI::INFO_SIZE]);
					$this->core->manager->log_error("Failed move \"$input\" => \"$output\" file exists");
					return false;
				}
				$temp_name = $this->core->get_path("$path_destination/.Temp/{$file_meta[VI::INFO_CHECKSUM]}.tmp");
				if(\file_exists($temp_name)){
					if(!$this->core->delete($temp_name)){
						$this->core->add_stats($stats, VD::STATS_FILES_DELETE_FAILED, 1, $file_meta[VI::INFO_SIZE]);
						$this->core->manager->log_error("Failed delete \"$temp_name\"");
						return false;
					} else {
						$this->core->add_stats($stats, VD::STATS_FILES_DELETE_SUCCESS, 1, $file_meta[VI::INFO_SIZE]);
					}
				}
				if(!\file_exists($input)){
					$this->core->add_stats($stats, VD::STATS_FILES_COPY_FAILED, 1, $file_meta[VI::INFO_SIZE]);
					$this->core->manager->log_error("Failed copy \"$input\" to \"$temp_name\" input not exists");
					return false;
				}
				$this->core->echo("Copy \"$input\" to \"$temp_name\"");
				if(!$this->core->acopy($input, $temp_name)){
					$this->core->add_stats($stats, VD::STATS_FILES_COPY_FAILED, 1, $file_meta[VI::INFO_SIZE]);
					$this->core->manager->log_error("Failed copy \"$input\" to \"$temp_name\" output not exists");
					return false;
				}
				$this->core->echo("Validate \"$temp_name\"");
				$hash = \strtoupper(\hash_file($integrity_db->destination->get_device_hash_algorithm(), $temp_name));
				if($hash != $file_meta[VI::INFO_CHECKSUM]){
					$this->core->delete($temp_name);
					$this->core->add_stats($stats, VD::STATS_FILES_COPY_FAILED, 1, $file_meta[VI::INFO_SIZE]);
					$this->core->manager->log_error("Failed copy \"$input\" to \"$temp_name\" invalid checksum: \"$hash\" not equal to \"{$file_meta[VI::INFO_CHECKSUM]}\"");
					return false;
				}
				if(\file_exists($output)){
					$this->core->echo("Delete \"$output\"");
					if(!$this->core->delete($output)){
						$this->core->add_stats($stats, VD::STATS_FILES_DELETE_FAILED, 1, $file_meta[VI::INFO_SIZE]);
						$this->core->manager->log_error("Failed delete \"$output\"");
						return false;
					} else {
						$this->core->add_stats($stats, VD::STATS_FILES_DELETE_SUCCESS, 1, $file_meta[VI::INFO_SIZE]);
					}
				}
				$this->core->echo("Move \"$temp_name\" to \"$output\"");
				if(!$this->core->move($temp_name, $output)){
					$this->core->add_stats($stats, VD::STATS_FILES_MOVE_FAILED, 1, $file_meta[VI::INFO_SIZE]);
					$this->core->manager->log_error("Failed move \"$temp_name\" to \"$output\"");
					return false;
				}
				$this->core->add_stats($stats, VD::STATS_FILES_MOVE_SUCCESS, 1, $file_meta[VI::INFO_SIZE]);
				$integrity_db->destination->insert($relative_path, [
					'checksum' => $file_meta[VI::INFO_CHECKSUM],
					'size' => $file_meta[VI::INFO_SIZE],
					'modification_date' => $file_meta[VI::INFO_MODIFICATION_DATE],
					'mime_type' => $file_meta[VI::INFO_MIME_TYPE],
					'validation_date' => \date('U'),
				]);
				$this->core->echo("Trash \"$input\"");
				if(!\is_null($trash_folder)){
					$trash_path = $this->core->get_path("$trash_folder/$relative_path");
					if(\file_exists($trash_path)) $this->core->delete($trash_path);
					$state = $this->core->move($input, $trash_path);
				}
				if($state){
					if(isset($integrity_db->source)){
						$this->core->add_stats($stats, VD::STATS_FILES_TRASH_SUCCESS, 1, $file_meta[VI::INFO_SIZE]);
						\array_push($trashed_files, $relative_path);
					}
				} else {
					$this->core->add_stats($stats, VD::STATS_FILES_TRASH_FAILED, 1, $file_meta[VI::INFO_SIZE]);
					$this->core->manager->log_error("Failed trash \"$input\"");
				}
				$this->core->echo();
				return true;
			});
		}
		catch(StopLoopException $e){
			$this->core->echo("Operation aborted");
		}
		unset($trash_folder);
		$this->core->manager->memory_clean();

		$this->core->echo("Clean integrity");
		$integrity_db->source->unset($trashed_files);

		$this->core->echo();
		$this->core->echo("Update cache");
		$integrity_db->source->disconnect();
		$integrity_db->destination->disconnect();
		unset($integrity_db);

		if(\file_exists($db_path->source->real)){
			$hash_real = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_path->source->real);
		} else {
			$hash_real = '#1';
		}
		if(\file_exists($db_path->source->cache)){
			$hash_cache = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_path->source->cache);
		} else {
			$hash_cache = '#2';
		}
		if($hash_real != $hash_cache){
			$this->core->echo("Copy \"{$db_path->source->cache}\" to \"{$db_path->source->real}\"");
			if(!$this->core->acopy_ssd($db_path->source->cache, $db_path->source->real)){
				$this->core->manager->log_error("Failed copy \"{$db_path->source->cache}\" to \"{$db_path->source->real}\"");
			} else {
				$this->core->delete($db_path->source->lock);
			}
		} else {
			$this->core->delete($db_path->source->lock);
		}
		unset($hash_real, $hash_cache);

		if(\file_exists($db_path->destination->real)){
			$hash_real = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_path->destination->real);
		} else {
			$hash_real = '#1';
		}
		if(\file_exists($db_path->destination->cache)){
			$hash_cache = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_path->destination->cache);
		} else {
			$hash_cache = '#2';
		}
		if($hash_real != $hash_cache){
			$this->core->echo("Copy \"{$db_path->destination->cache}\" to \"{$db_path->destination->real}\"");
			if(!$this->core->acopy_ssd($db_path->destination->cache, $db_path->destination->real)){
				$this->core->manager->log_error("Failed copy \"{$db_path->destination->cache}\" to \"{$db_path->destination->real}\"");
			} else {
				$this->core->delete($db_path->destination->lock);
			}
		} else {
			$this->core->delete($db_path->destination->lock);
		}

		$this->core->print_stats($stats);

		unset($hash_real, $hash_cache, $db_path, $volume_config, $volume_id, $options, $stats);

		$this->close_locks();

		if($this->core->interactive){
			$this->core->interactive_open_logs();
			$this->core->pause("Operation done, press any key to back to menu");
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