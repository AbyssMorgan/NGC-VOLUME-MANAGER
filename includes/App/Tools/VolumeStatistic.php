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
use App\Services\VolumeIntegrity as VI;

/**
 * Class VolumeStatistic
 * Provides statistics for volumes.
 */
final class VolumeStatistic extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume statistic';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-statistic';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<volume_id> [--json]';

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
		if(!isset($this->core->arguments[0])){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}

		$volume_id = $this->core->arguments[0] ?? '';
		$disk = $this->core->manager->get_path_by_volume_id($volume_id);
		if(\is_null($disk)){
			if($this->core->json){
				$this->core->json(['error' => true, 'message' => "Volume $volume_id not found"]);
			} else {
				$this->core->echo("Volume $volume_id not found");
			}
			return false;
		}
		
		return $this->execute($this->core->get_path("$disk/{$this->core->manager->path_volume_db}"));
	}

	/**
	 * Handles interactive mode for volume statistics.
	 * @return false Always false.
	 */
	public function interactive() : false {
		while(true){
			$disk = $this->core->manager->select_volume("Volume: ", true, false);
			if($disk === false) return false;
			$this->execute($this->core->get_path("$disk/{$this->core->manager->path_volume_db}"));
			$this->core->clear(true);
			$this->core->init_logs();
		}
	}

	/**
	 * Executes the volume statistics operation.
	 * @param string $database The path to the volume database.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute(string $database) : bool {
		if(!\file_exists($database)){
			if($this->core->interactive){
				$this->core->pause("File \"$database\" not found");
			} elseif($this->core->json){
				$this->core->json(['error' => true, 'message' => "File \"$database\" not found"]);
			} else {
				$this->core->echo("File \"$database\" not found");
			}
			return false;
		}
		if(!$this->core->json){
			$this->core->echo("Load files informations from \"$database\"");
		}
		$integrity = new VI($database, '', $this->core->get_system_type());
		if(!$this->core->json && \filesize($database) > $integrity->get_minimum_db_size()){
			$this->core->manager->log_error("Database \"$database\" is bigger than minimum database size, may generate slow performance");
		}
		$this->core->manager->print_volume_statistics($integrity);
		$integrity->disconnect();
		unset($integrity, $database);
		$this->core->manager->memory_clean();
		
		if($this->core->interactive){
			$this->core->pause("Press any key to back to select volume");
		}
		return true;
	}

}
?>