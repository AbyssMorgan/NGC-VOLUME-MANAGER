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

use App\Tool;
use App\VolumeManager;
use App\Services\VolumeDictionary AS VD;
use NGC\Core\IniFile;

/**
 * Class EditConfig
 * Allows editing global configuration settings.
 */
final class GeneralEditConfig extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Edit config';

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
	 * Executes the global edit config process.
	 * @return false Always false.
	 */
	public function interactive() : false {
		$config = new IniFile($this->core->path_config_toolkit, true);
		while(true){
			$this->core->clear(true);
			$pad = \str_repeat("\x20", 4);

			$search_folders_data_table = [];
			$raw = $config->get('VOLUME_INFO_SEARCH_FOLDERS');
			if(\is_null($raw)){
				$search_folders_data_table[] = [$pad, "- None (Required)"];
			} else {
				$folders = \explode(";", $raw);
				foreach($folders as $folder){
					if(empty($folder)) continue;
					$search_folders_data_table[] = [$pad, "- $folder"];
				}
			}
			
			$config_data_table = [
				["[01] Logs folder:", $config->get('LOG_FOLDER')],
				["[02] Volume info folder:", $config->get('PATH_VOLUME_INFO', $this->core->path_volume_info)],
				["[03] Write buffer size:", $this->core->format_bytes($config->get('WRITE_BUFFER_SIZE'), 2, false)],
				["[04] HTTP version:", VD::$http_version[$config->get('HTTP_VERSION')] ?? 'Unknown'],
				["[05] Logs clean after days:", $config->get('LOGS_CLEAN_AFTER_DAYS') > 0 ? $config->get('LOGS_CLEAN_AFTER_DAYS') : 'Disabled'],
				["[T1] Logs events:", $config->get('LOG_EVENT') ? 'YES' : 'NO'],
				["[T2] Logs errors:", $config->get('LOG_ERROR') ? 'YES' : 'NO'],
				["[T3] Open events log:", $config->get('OPEN_LOG_EVENT') ? 'YES' : 'NO'],
				["[T4] Open errors log:", $config->get('OPEN_LOG_ERROR') ? 'YES' : 'NO'],
			];

			if(\in_array($this->core->get_system_type(), [SYSTEM_TYPE_LINUX, SYSTEM_TYPE_MACOS])){
				$config_data_table[] = ["[U1] Open file binary:", $config->get('OPEN_FILE_BINARY', 'None')];
			}

			$this->core->clear(true);
			$this->core->echo("Config:");
			$this->core->print_data_table($this->core->get_data_table($config_data_table));
			if(\in_array($this->core->get_system_type(), [SYSTEM_TYPE_LINUX, SYSTEM_TYPE_MACOS])){
				$this->core->echo("[U2] Volume search folders:");
				$this->core->print_data_table($this->core->get_data_table($search_folders_data_table));
			}
			$this->core->echo();

			$attribute_id = $this->core->get_input("Config ID: ");
			if($this->core->manager->set_global_attribute($config, $attribute_id)) break;
			continue;
		}
		$this->core->manager->memory_clean();
		$this->core->init_logs();
		return false;
	}

}
?>