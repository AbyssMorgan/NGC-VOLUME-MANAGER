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

use App\Tool;
use App\VolumeManager;
use NGC\Core\IniFile;

/**
 * Class BackupEditConfig
 * Allows editing backup configuration settings.
 */
final class BackupEditConfig extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Backup edit config';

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
	 * Executes the backup edit config process.
	 * @return false Always false.
	 */
	public function interactive() : false {
		while(true){
			$this->core->clear(true);
			$profiles = [];
			$data_table = [];
			$options = [];
			$id = 0;

			$files = $this->core->get_files($this->core->path_config_backup, ['ini']);
			foreach($files as $file){
				$profiles[] = \pathinfo($file, PATHINFO_FILENAME);
				$ini = new IniFile($file);
				$valid = $this->core->manager->validate_backup_config($file, $ini, true);
				$label = $ini->get('NGC_VM_BACKUP_NAME');
				if(\is_null($label)) continue;
				if($ini->get('NGC_VM_HIDE_IN_SELECTION')) $label .= " [Hidden]";
				if(!$valid) $label .= " [Invalid]";
				$data_table[] = [$id, "- $label"];
				$options[$id] = [
					'path' => $file,
					'config' => $ini,
				];
				$id++;
			}
			unset($files, $file);
			
			$data_table[] = ["+", "- Create"];
			$data_table[] = ["-", "- Delete"];

			$this->core->echo("Profiles:");
			$this->core->print_data_table($this->core->get_data_table($data_table));
			$this->core->echo();

			while(true){
				$action = $this->core->get_input("Profile: ");
				if($action == '#') break 2;
				if($action == '+' || $action == '-') break 1;
				if(!isset($options[$action])) continue 1;
				break 1;
			}
			if($action == '+'){
				$this->core->echo("Create new backup instance");
				while(true){
					$value = $this->core->get_input("Backup name: ");
					if($value == '#') break 2;
					$length = \strlen($value);
					if($length < 3 || $length > 64){
						$this->core->echo("The value must be between 3 and 64 characters long.");
						continue;
					}
					if(\in_array($value, $profiles)){
						$this->core->echo("A file with the specified name already exists");
						continue;
					}
					$backup_config_path = $this->core->get_path("{$this->core->path_config_backup}/$value.ini");
					$backup_config = new IniFile($backup_config_path, true);
					$backup_config->update($this->core->manager->get_config_backup_defaults());
					$backup_config->set('NGC_VM_BACKUP_NAME', $value);
					$backup_config->set('NGC_VM_SOURCE', null);
					$backup_config->set('NGC_VM_DESTINATION', null);
					$this->core->echo("Save config for \"$backup_config_path\"");
					$backup_config->save();
					break;
				}
			} elseif($action == '-'){
				while(true){
					$this->core->clear(true);

					$id = 0;
					$options = [];
					$data_table = [];

					$files = $this->core->get_files($this->core->path_config_backup, ['ini']);
					foreach($files as $file){
						$ini = new IniFile($file);
						$label = $ini->get('NGC_VM_BACKUP_NAME', 'Unknown');
						if(\is_null($label)) continue;
						$data_table[] = [$id, "- $label", "\"$file\""];
						$options[$id] = $file;
						$id++;
					}
					unset($files, $file);

					$this->core->echo("Profiles:");
					$this->core->print_data_table($this->core->get_data_table($data_table));
					$this->core->echo();

					$action = $this->core->get_input("Profile to delete: ");
					if($action == '#') break 1;
					if(!isset($options[$action])) continue 1;
					if($this->core->get_confirm("Do you want delete \"$options[$action]\" (Y/N): ")){
						$this->core->delete($options[$action]);
					}
					break 1;
				}
				continue;
			} else {
				$backup_config_path = $options[$action]['path'];
				$backup_config = $options[$action]['config'];
			}
			unset($options);

			$volumes = $this->core->manager->get_volumes();
			while(true){
				$source_data_table = [];
				$destination_data_table = [];
				$pad = \str_repeat("\x20", 4);

				$raw = $backup_config->get('NGC_VM_SOURCE');
				if(\is_null($raw)){
					$source_data_table[] = [$pad, "- None (Required)"];
				} else {
					$volume_ids = \explode(";", $raw);
					foreach($volume_ids as $volume_id){
						if(empty($volume_id)) continue;
						if(isset($volumes[$volume_id])){
							$status = "[{$volumes[$volume_id]->path}]";
						} else {
							$status = "[Offline]";
						}
						$source_data_table[] = [$pad, "- ".$this->core->manager->cache_volume_name->get($volume_id, $volume_id), $status];
					}
				}
				$raw = $backup_config->get('NGC_VM_DESTINATION');
				if(\is_null($raw)){
					$destination_data_table[] = [$pad, "- None (Required)"];
				} else {
					$volume_ids = \explode(";", $raw);
					foreach($volume_ids as $volume_id){
						if(empty($volume_id)) continue;
						if(isset($volumes[$volume_id])){
							$status = "[{$volumes[$volume_id]->path}]";
						} else {
							$status = "[Offline]";
						}
						$destination_data_table[] = [$pad, "- ".$this->core->manager->cache_volume_name->get($volume_id, $volume_id), $status];
					}
				}

				$backup_data_table = [
					["[01] Backup name:", $backup_config->get('NGC_VM_BACKUP_NAME')],
					["[02] cURL callback:", $backup_config->get('NGC_VM_CURL_CALLBACK', 'None')],
					["[03] Mirror mode:", $backup_config->get('NGC_VM_MIRROR_MODE') ? 'YES' : 'NO'],
					["[04] Clear empty folders:", $backup_config->get('NGC_VM_CLEAR_EMPTY_FOLDERS') ? 'YES' : 'NO'],
					["[05] Clear unknown files:", $backup_config->get('NGC_VM_CLEAR_UNKNOWN_FILES') ? 'YES' : 'NO'],
					["[06] Hide in selection:", $backup_config->get('NGC_VM_HIDE_IN_SELECTION') ? 'YES' : 'NO'],
					["[07] Pause before copy new elements:", $backup_config->get('NGC_VM_PAUSE_BEFORE_COPY_NEW_ELEMENTS') ? 'YES' : 'NO'],
					["[08] Max allocation size:", $this->core->format_bytes($backup_config->get('NGC_VM_MAX_ALLOCATION_SIZE'), 2, false)],
				];

				$this->core->clear(true);
				$this->core->echo("Config:");
				$this->core->print_data_table($this->core->get_data_table($backup_data_table));
				$this->core->echo("[F1] Sources:");
				$this->core->print_data_table($this->core->get_data_table($source_data_table));
				$this->core->echo("[F2] Destinations:");
				$this->core->print_data_table($this->core->get_data_table($destination_data_table));
				$this->core->echo();

				$attribute_id = $this->core->get_input("Config ID: ");
				if($this->core->manager->set_backup_attribute($backup_config_path, $backup_config, $attribute_id)) break 1;
				continue 1;
			}
			$this->core->manager->memory_clean();
			$this->core->init_logs();
		}
		return false;
	}

}
?>