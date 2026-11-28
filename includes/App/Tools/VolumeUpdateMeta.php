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

use App\Tool;
use App\VolumeManager;
use App\Services\VolumeIntegrity as VI;

/**
 * Class VolumeUpdateMeta
 * Update volumes meta.
 */
final class VolumeUpdateMeta extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume update meta';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-update-meta';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '';

	/**
	 * The core VolumeManager instance.
	 * @var VolumeManager
	 */
	private VolumeManager $core;

	/**
	 * Constructor.
	 * @param VolumeManager $core The core VolumeManager instance.
	 */
	public function __construct(VolumeManager $core){
		$this->core = $core;
	}

	/**
	 * Handles CLI mode for volume statistics.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		return $this->execute();
	}

	/**
	 * Handles interactive mode for volume statistics.
	 * @return bool True if successful, false otherwise.
	 */
	public function interactive() : bool {
		return $this->execute();
	}

	/**
	 * Executes the volume statistics operation.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute() : bool {
		$volume_info_path = $this->core->manager->get_volume_info_path();
		if(!\file_exists($volume_info_path)){
			$this->core->manager->log_error("Folder \"$volume_info_path\" not exists", $this->core->interactive);
			return false;
		}
		foreach($this->core->manager->get_volumes(true) as $volume_id => $volume_data){
			$lock_write_path = $this->core->get_path("$volume_data->path/{$this->core->manager->path_volume_lock}");
			$lock_write_handler = @\fopen($lock_write_path, 'c');
			if(!$lock_write_handler){
				$this->core->manager->log_error("Failed open file \"$lock_write_path\"", $this->core->interactive);
				continue;
			}
			if(!\flock($lock_write_handler, LOCK_EX | LOCK_NB)){
				$database = $this->core->get_path("$volume_data->path/{$this->core->manager->path_volume_db}");
				$this->core->manager->log_error("Another process is already running on \"$database\"");
				@\fclose($lock_write_handler);
				continue;
			}
			$config_file = $this->core->get_path("$volume_data->path/{$this->core->manager->path_volume_info}");
			$database = $this->core->get_path("$volume_data->path/{$this->core->manager->path_volume_db}");
			$this->core->echo("Volume ID: $volume_id");
			$this->core->echo("Validate:  $config_file");
			if($this->core->manager->validate_volume_config($volume_data->path, $volume_data->config)){
				$this->core->echo("Status:    OK");
			} else {
				$this->core->echo("Status:    Invalid");
			}
			if(!\file_exists($database)){
				$this->core->echo("Data base: Not found");
			} elseif(!$this->core->is_writable($this->core->get_path("$volume_data->path/.Volume"))){
				$this->core->echo("Data base: Read only");
			} else {
				$integrity = new VI($database, $volume_data->path, $this->core->get_system_type());
				if(\filesize($database) > $integrity->get_minimum_db_size()){
					$this->core->manager->log_error("Database \"$database\" is bigger than minimum database size, may generate slow performance");
				}
				$integrity->update_volume_info($volume_data->config);
				$integrity->disconnect();
				unset($integrity);
				$this->core->echo("Data base: OK");
			}
			$this->core->echo();
			if(\is_resource($lock_write_handler)){
				@\fclose($lock_write_handler);
			}
			if(isset($lock_write_path)){
				$this->core->delete($lock_write_path);
			}
		}
		unset($volume_id, $volume_data);

		if(!$this->core->manager->update_cached_volumes()) return false;

		$databases = $this->core->get_files($volume_info_path, ['db']);
		foreach($databases as $database){
			$integrity = new VI($database, '', $this->core->get_system_type());
			if(\filesize($database) > $integrity->get_minimum_db_size()){
				$this->core->manager->log_error("Database \"$database\" is bigger than minimum database size, may generate slow performance");
			}
			$this->core->manager->cache_volume_name->set(\pathinfo($database, PATHINFO_FILENAME), $integrity->get_volume_group()." > ".$integrity->get_volume_name());
			$integrity->disconnect();
			unset($integrity);
		}
		unset($databases, $database, $volume_info_path, $config_file);

		$this->core->echo("Update cache volume name");
		if($this->core->manager->cache_volume_name->is_changed()){
			$this->core->manager->cache_volume_name->save();
		}

		$this->core->manager->memory_clean();
		
		if($this->core->interactive){
			$this->core->pause("Press any key to back to menu");
		} else {
			$this->core->echo("Operation done");
		}
		return true;
	}

}
?>