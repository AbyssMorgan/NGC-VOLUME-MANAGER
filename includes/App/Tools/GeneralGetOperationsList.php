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
 * Class GeneralGetOperationList
 * Listing active operations in the NGC Volume Manager.
 */
final class GeneralGetOperationsList extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Get operations list';

	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--get-operations-list';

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
	 * Handles CLI mode for list operations.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		return $this->execute();
	}

	/**
	 * Handles interactive mode for list operations.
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
		$tasks = $this->core->get_files($this->core->manager->folder_process, ['operation']);
		foreach($tasks as $task){
			[$operation_type, $operation_name] = \explode(";", \file_get_contents($task), 2);
			if($this->core->json){
				$data[] = (object)[
					'operation_type' => $operation_type,
					'operation_name' => $operation_name,
				];
			} else {
				$data[] = ["- $operation_name", "[$operation_type]"];
			}
		}
		
		if($this->core->json){
			$this->core->json(['error' => false, 'items' => $data]);
		} else {
			$this->core->echo("Active operations:");
			$this->core->print_data_table($this->core->get_data_table($data));
			$this->core->echo();
		}

		if($this->core->interactive){
			$this->core->pause("Operation done, press any key to back to menu");
		}
		return true;
	}

}
?>