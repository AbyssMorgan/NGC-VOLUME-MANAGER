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
use NGC\Core\IniFile;
use App\Services\VolumeIntegrity as VI;

/**
 * Class BackupStatistic
 * Provides statistics for backup instances.
 */
final class BackupStatistic extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Backup statistic';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--backup-statistic';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<backup_name> [--json]';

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
	 * Handles CLI mode for backup statistics.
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
			if($this->core->json){
				$this->core->json(['error' => true, 'message' => "File \"$ini_file\" not exists"]);
			} else {
				$this->core->echo("File \"$ini_file\" not exists");
			}
			return false;
		}
		$volume_info_path = $this->core->manager->get_volume_info_path();
		if(!\file_exists($volume_info_path)){
			if($this->core->json){
				$this->core->json(['error' => true, 'message' => "Folder \"$volume_info_path\" not exists"]);
			} else {
				$this->core->echo("Folder \"$volume_info_path\" not exists");
			}
			return false;
		}
		$ini = new IniFile($ini_file);
		if(!$this->core->manager->validate_backup_config($ini_file, $ini, $this->core->json)) return false;
		return $this->execute($ini);
	}
	
	/**
	 * Handles interactive mode for backup statistics.
	 * @return false Always false.
	 */
	public function interactive() : false {
		$volume_info_path = $this->core->manager->get_volume_info_path();
		if(!\file_exists($volume_info_path)){
			$this->core->manager->log_error("Folder \"$volume_info_path\" not exists", $this->core->interactive);
			return false;
		}
		while(true){
			$ini = $this->core->manager->select_backup("Profile: ", true);
			if($ini === false) return false;
			$this->execute($ini);
			$this->core->clear(true);
			$this->core->init_logs();
		}
	}

	/**
	 * Executes the backup statistics operation.
	 * @param IniFile $ini The backup configuration.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute(IniFile $ini) : bool {
		$volume_info_path = $this->core->manager->get_volume_info_path();
		if(!\file_exists($volume_info_path)){
			$this->core->manager->log_error("Folder \"$volume_info_path\" not exists", $this->core->interactive);
			return false;
		}

		if(!$this->core->json){
			$this->core->echo("Load profile: ".$ini->get('NGC_VM_BACKUP_NAME'));
		}
		$devices = (object)[
			'source' => [],
			'destination' => [],
		];

		$integrity_db = [];

		$volume_ids = \explode(";", $ini->get('NGC_VM_SOURCE'));
		foreach($volume_ids as $volume_id){
			if(empty($volume_id)) continue;
			$internal_id = $this->core->manager->get_volume_internal_id($volume_id);
			$db_cache = $this->core->get_path("$volume_info_path/{$volume_id}.db");
			if(!\file_exists($db_cache)){
				$this->core->manager->log_error("Missing integrity cache for \"$volume_id\"", $this->core->interactive);
				return false;
			}
			$integrity_db[$internal_id] = new VI($db_cache, '', $this->core->get_system_type());
			if(!$this->core->json && \filesize($db_cache) > $integrity_db[$internal_id]->get_minimum_db_size()){
				$this->core->manager->log_error("Database \"{$db_cache}\" is bigger than minimum database size, may generate slow performance");
			}
			\array_push($devices->source, (object)[
				'internal_id' => $internal_id,
				'volume_id' => $volume_id,
			]);
		}
		unset($volume_ids, $volume_id, $internal_id);

		$volume_ids = \explode(";", $ini->get('NGC_VM_DESTINATION'));
		foreach($volume_ids as $volume_id){
			if(empty($volume_id)) continue;
			$internal_id = $this->core->manager->get_volume_internal_id($volume_id);
			$db_cache = $this->core->get_path("$volume_info_path/{$volume_id}.db");
			if(!\file_exists($db_cache)){
				$this->core->manager->log_error("Missing integrity cache for \"$volume_id\"", $this->core->interactive);
				return false;
			}
			$integrity_db[$internal_id] = new VI($db_cache, '', $this->core->get_system_type());
			if(!$this->core->json && \filesize($db_cache) > $integrity_db[$internal_id]->get_minimum_db_size()){
				$this->core->manager->log_error("Database \"{$db_cache}\" is bigger than minimum database size, may generate slow performance");
			}
			\array_push($devices->destination, (object)[
				'internal_id' => $internal_id,
				'volume_id' => $volume_id,
			]);
		}
		unset($volume_ids, $volume_id, $internal_id);

		$this->core->manager->print_backup_statistics($integrity_db, $devices->source, $devices->destination, $ini);
		foreach($integrity_db as $internal_id => &$integrity){
			$integrity_db[$internal_id]->disconnect();
		}
		unset($devices, $integrity_db, $volume_info_path);
		$this->core->manager->memory_clean();
		
		if($this->core->interactive){
			$this->core->pause("Press any key to back to select backup instance");
		}
		return true;
	}

}
?>