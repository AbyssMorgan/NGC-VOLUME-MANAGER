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

/**
 * Class VolumeIdentify
 * Identify volume by path.
 */
final class VolumeIdentify extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume identify';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-identify';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<path> [--json]';
	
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
	 * Handles CLI mode for get path.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		if(!isset($this->core->arguments[0])){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}
		$path = $this->core->arguments[0] ?? '';
		if(!\file_exists($path)){
			if($this->core->json){
				$this->core->json(['error' => true, 'message' => 'Path not exists']);
			} else {
				echo "ERROR_PATH_NOT_EXISTS";
			}
			return false;
		}
		$config_file = $this->core->get_path("$path/{$this->core->manager->path_volume_info}");
		if(!\file_exists($config_file)){
			if($this->core->json){
				$this->core->json(['error' => true, 'message' => 'Volume is not register']);
			} else {
				echo "ERROR_VOLUME_IS_NOT_REGISTER";
			}
			return false;
		}
		$ini = new IniFile($config_file);
		$volume_id = $ini->get('volume_id');
		if(\is_null($volume_id)){
			if($this->core->json){
				$this->core->json(['error' => true, 'message' => 'Volume config is not valid']);
			} else {
				echo "ERROR_VOLUME_CONFIG_IS_NOT_VALID";
			}
			return false;
		}
		if($this->core->json){
			$this->core->json(['error' => false, 'volume_id' => $volume_id]);
		} else {
			echo $volume_id;
		}
		return true;
	}

}
?>