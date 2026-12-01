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
 * Class BackupGetList
 * Listing available backup instances.
 */
final class BackupGetList extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Backup get list';

	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--backup-get-list';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '[--json]';

	/**
	 * The core script instance.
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
	 * Handles CLI mode for get backup instance list.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		return $this->execute();
	}

	/**
	 * Handles interactive mode for get backup instance list.
	 * @return bool True if successful, false otherwise.
	 */
	public function interactive() : bool {
		return $this->execute();
	}

	/**
	 * Executes the get operations list operation.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute() : bool {
		$data = [];
		$files = $this->core->get_files($this->core->path_config_backup, ['ini']);
		foreach($files as $file){
			$ini = new IniFile($file);
			if(!$this->core->manager->validate_backup_config($file, $ini, true)) continue;
			if($this->core->json){
				$data[] = (object)[
					'name' => $ini->get('NGC_VM_BACKUP_NAME'),
					'source' => \explode(';', $ini->get('NGC_VM_SOURCE')),
					'destination' => \explode(';', $ini->get('NGC_VM_DESTINATION')),
				];
			} else {
				$data[] = ["\"".$ini->get('NGC_VM_BACKUP_NAME')."\"" , "\"".$ini->get('NGC_VM_SOURCE')."\"" , "\"".$ini->get('NGC_VM_DESTINATION')."\""];
			}
		}
		unset($files, $file);
		if($this->core->json){
			$this->core->json(['error' => false, 'items' => $data]);
		} else {
			if($this->core->interactive){
				$this->core->echo("Backups:");
			}
			$this->core->print_data_table($this->core->get_data_table($data));
			if($this->core->interactive){
				$this->core->echo();
			}
		}
		if($this->core->interactive){
			$this->core->pause("Operation done, press any key to back to menu");
		}
		return true;
	}

}
?>