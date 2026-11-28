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

/**
 * Class VolumeGetList
 * Listing available volumes.
 */
final class VolumeGetList extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume get list';

	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-get-list';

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
	 * Handles CLI mode for get volume list.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		return $this->execute();
	}

	/**
	 * Handles interactive mode for get volume list.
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
		foreach($this->core->manager->get_volumes(true) as $volume_id => $volume_data){
			if($this->core->json){
				$data[] = (object)[
					'volume_id' => $volume_id,
					'path' => $volume_data->path,
					'group' => $volume_data->group_name,
					'name' => $volume_data->name,
				];
			} else {
				$data[] = ["\"$volume_id\"", "\"$volume_data->path\"", "\"$volume_data->group_name\"", "\"$volume_data->name\""];
			}
		}
		if($this->core->json){
			$this->core->json(['error' => false, 'items' => $data]);
		} else {
			if($this->core->interactive){
				$this->core->echo("Volumes:");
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