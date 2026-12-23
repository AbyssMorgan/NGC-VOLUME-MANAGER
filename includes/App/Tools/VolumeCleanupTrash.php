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
use App\Services\VolumeIntegrity as VI;

/**
 * Class VolumeCleanupTrash
 * Cleanup volume trash
 */
final class VolumeCleanupTrash extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume cleanup trash';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-cleanup-trash';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<volume_id|auto> [days] [--json]';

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
	 * Handles CLI mode for volume send status.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		if(\count($this->core->arguments) < 1){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}
		$volume_id = $this->core->arguments[0] ?? '';
		$days = \intval($this->core->arguments[1] ?? -1);
		if($volume_id == 'auto'){
			if($this->core->json){
				$this->core->json(['error' => true, 'message' => "Argument \"auto\" is not supported in JSON mode"]);
				return false;
			}
			foreach($this->core->manager->get_volumes(true) as $volume){
				$this->execute($volume->path, $volume->config, $days);
			}
		} else {
			$disk = $this->core->manager->get_path_by_volume_id($volume_id);
			if(\is_null($disk)){
				if($this->core->json){
					$this->core->json(['error' => true, 'message' => "Volume $volume_id not found"]);
				} else {
					$this->core->echo("Volume $volume_id not found");
				}
				return false;
			}
			$this->execute($disk, $this->core->manager->get_volume_config($disk), $days);
		}
		return true;
	}

	/**
	 * Handles interactive mode for cleanup trash.
	 * @return bool True if successful, false otherwise.
	 */
	public function interactive() : bool {
		while(true){
			$days = $this->core->get_input_integer("Days: ", 0);
			if($days === false) return false;
			break;
		}
		if(!$this->core->get_confirm("Start operation (Y/N): ")) return false;
		foreach($this->core->manager->get_volumes(true) as $volume){
			$this->execute($volume->path, $volume->config, $days);
		}
		if($this->core->interactive){
			$this->core->pause("Operation done, press any key to back to menu.");
		} else {
			$this->core->echo("Operation done");
		}
		return true;
	}

	/**
	 * Cleanup trash folder into specified disk.
	 * @param string $disk
	 * @param IniFile $volume_config
	 * @param int $days
	 * @return bool
	 */
	public function execute(string $disk, IniFile $volume_config, int $days) : bool {
		$database = $this->core->get_path("$disk/{$this->core->manager->path_volume_db}");
		$integrity = new VI($database, $disk, $this->core->get_system_type());
		if(\filesize($database) > $integrity->get_minimum_db_size()){
			$this->core->manager->log_error("Database \"$database\" is bigger than minimum database size, may generate slow performance");
		}
		$integrity->update_volume_info($volume_config);
		if($days == -1){
			$days = $integrity->get_trash_clean_after_days();
		}
		$integrity->disconnect();
		if(!$this->core->json){
			$this->core->echo("Disk: \"$disk\"");
		}
		$results = $this->core->cleanup_trash_folder($disk, $days);
		if($this->core->json){
			$this->core->json([
				'error' => false,
				'quantity' => $results->quantity,
				'bytes' => $results->bytes,
			]);
		} else {
			$results->quantity = \number_format($results->quantity, 0, ".", " ");
			$results->bytes = $this->core->format_bytes($results->bytes, 2, false);
			$this->core->echo("Results: Deleted $results->quantity items with size $results->bytes");
		}
		
		unset($integrity, $days, $results);
		$this->core->manager->memory_clean();
		return true;
	}

}
?>