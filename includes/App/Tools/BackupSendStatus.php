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

use NGC\Core\IniFile;
use App\Tool;
use App\VolumeManager;
use App\Services\VolumeIntegrity as VI;

/**
 * Class BackupSendStatus
 * Send backup instance status.
 */
final class BackupSendStatus extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Backup send status';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--backup-send-status';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<backup_name|auto> <url>';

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
	 * Handles CLI mode for backup send status.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		if(\count($this->core->arguments) < 2){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}
		$backup_name = $this->core->arguments[0] ?? '';
		$url = $this->core->arguments[1] ?? '';
		if($backup_name == 'auto'){
			$files = $this->core->get_files($this->core->path_config_backup, ['ini']);
			foreach($files as $file){
				$ini = new IniFile($file);
				if(!$this->core->manager->validate_backup_config($file, $ini, true)) continue;
				$this->execute($ini, $url);
			}
		} else {
			$file = $this->core->get_path("{$this->core->path_config_backup}/$backup_name.ini");
			if(!\file_exists($file)){
				$this->core->echo("File \"$file\" not exists");
				return false;
			}
			$ini = new IniFile($file);
			if(!$this->core->manager->validate_backup_config($file, $ini, true)) return false;
			$this->execute($ini, $url);
		}
		return true;
	}

	/**
	 * Handles interactive mode for backup send status.
	 * @return bool True if successful, false otherwise.
	 */
	public function interactive() : bool {
		while(true){
			$url = $this->core->get_input("URL: ");
			if($url == '#') return false;
			if(!\filter_var($url, FILTER_VALIDATE_URL)){
				$this->core->echo("URL \"$url\" is not valid");
				continue;
			}
			break;
		}
		$files = $this->core->get_files($this->core->path_config_backup, ['ini']);
		foreach($files as $file){
			$ini = new IniFile($file);
			if(!$this->core->manager->validate_backup_config($file, $ini, true)) continue;
			$this->execute($ini, $url);
		}
		if($this->core->interactive){
			$this->core->pause("Operation done, press any key to back to menu.");
		} else {
			$this->core->echo("Operation done");
		}
		return true;
	}

	/**
	 * Send backup status to specified url.
	 * @param IniFile $backup_config
	 * @param string $url
	 * @return bool
	 */
	public function execute(IniFile $backup_config, string $url) : bool {
		$volume_info_path = $this->core->manager->get_volume_info_path();
		if(!\file_exists($volume_info_path)){
			$this->core->manager->log_error("Folder \"$volume_info_path\" not exists", $this->core->interactive);
			return false;
		}

		$this->core->echo("Load profile: ".$backup_config->get('NGC_VM_BACKUP_NAME'));

		$total = (object)[
			'general' => [
				'last_backup_date' => $backup_config->get('NGC_VM_LAST_BACKUP_DATE', null),
				'last_backup_computer' => $backup_config->get('NGC_VM_LAST_BACKUP_COMPUTER', null),
				'last_backup_user' => $backup_config->get('NGC_VM_LAST_BACKUP_USER', null),
				'unable_to_copy_bytes' => $backup_config->get('NGC_VM_UNABLE_TO_COPY_BYTES', 0),
				'unable_to_copy_quantity' => $backup_config->get('NGC_VM_UNABLE_TO_COPY_QUANTITY', 0),
				'unable_to_allocate_bytes' => $backup_config->get('NGC_VM_UNABLE_TO_ALLOCATE_BYTES', 0),
				'unable_to_allocate_quantity' => $backup_config->get('NGC_VM_UNABLE_TO_ALLOCATE_QUANTITY', 0),
				'unable_to_trash_bytes' => $backup_config->get('NGC_VM_UNABLE_TO_TRASH_BYTES', 0),
				'unable_to_trash_quantity' => $backup_config->get('NGC_VM_UNABLE_TO_TRASH_QUANTITY', 0),
			],
			'source' => (object)[
				'max_allocation_size' => 0,
				'minimum_db_size' => 0,
				'reservation_size' => 0,
				'volume_size' => 0,
				'volume_items' => 0,
				'integrity_file_size' => 0,
				'volumes' => [],
			],
			'destination' => (object)[
				'max_allocation_size' => 0,
				'minimum_db_size' => 0,
				'reservation_size' => 0,
				'volume_size' => 0,
				'volume_items' => 0,
				'integrity_file_size' => 0,
				'volumes' => [],
			],
		];

		$volume_ids = \explode(";", $backup_config->get('NGC_VM_SOURCE'));
		foreach($volume_ids as $volume_id){
			if(empty($volume_id)) continue;
			$internal_id = $this->core->manager->get_volume_internal_id($volume_id);
			$db_cache = $this->core->get_path("$volume_info_path/{$volume_id}.db");
			if(!\file_exists($db_cache)){
				$this->core->manager->log_error("Missing integrity cache for \"$volume_id\"", $this->core->interactive);
				return false;
			}
			$integrity_db = new VI($db_cache, '', $this->core->get_system_type());
			$total->source->minimum_db_size += $integrity_db->get_minimum_db_size();
			$total->source->reservation_size += $integrity_db->get_reservation_size();
			$total->source->max_allocation_size += $integrity_db->get_max_allocation_size();
			$total->source->volume_size += $integrity_db->get_volume_size();
			$total->source->volume_items += $integrity_db->get_volume_items_quantity();
			$total->source->integrity_file_size += $integrity_db->get_file_size();
			\array_push($total->source->volumes, $volume_id);
			$integrity_db->disconnect();
		}
		unset($volume_ids, $volume_id, $internal_id, $integrity_db);

		$volume_ids = \explode(";", $backup_config->get('NGC_VM_DESTINATION'));
		foreach($volume_ids as $volume_id){
			if(empty($volume_id)) continue;
			$internal_id = $this->core->manager->get_volume_internal_id($volume_id);
			$db_cache = $this->core->get_path("$volume_info_path/{$volume_id}.db");
			if(!\file_exists($db_cache)){
				$this->core->manager->log_error("Missing integrity cache for \"$volume_id\"", $this->core->interactive);
				return false;
			}
			$integrity_db = new VI($db_cache, '', $this->core->get_system_type());
			$total->destination->minimum_db_size += $integrity_db->get_minimum_db_size();
			$total->destination->reservation_size += $integrity_db->get_reservation_size();
			$total->destination->max_allocation_size += $integrity_db->get_max_allocation_size();
			$total->destination->volume_size += $integrity_db->get_volume_size();
			$total->destination->volume_items += $integrity_db->get_volume_items_quantity();
			$total->destination->integrity_file_size += $integrity_db->get_file_size();
			\array_push($total->destination->volumes, $volume_id);
			$integrity_db->disconnect();
		}
		unset($volume_ids, $volume_id, $internal_id, $integrity_db, $volume_info_path);

		$this->core->manager->memory_clean();

		$this->core->print($this->core->manager->request->post($url, (array)$total, true));
		unset($total);
		return true;
	}

}
?>