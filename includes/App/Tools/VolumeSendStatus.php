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
 * Class VolumeSendStatus
 * Send volume status.
 */
final class VolumeSendStatus extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume send status';
	
	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-send-status';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<volume_id|auto> <url> [--json]';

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
		if(\count($this->core->arguments) < 2){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}
		$volume_id = $this->core->arguments[0] ?? '';
		$url = $this->core->arguments[1] ?? '';
		if($volume_id == 'auto'){
			if($this->core->json){
				$this->core->json(['error' => true, 'message' => "Argument \"auto\" is not supported in JSON mode"]);
				return false;
			}
			foreach($this->core->manager->get_volumes(true) as $volume){
				$this->execute($volume->path, $volume->config, $url);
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
			$this->execute($disk, $this->core->manager->get_volume_config($disk), $url);
		}
		return true;
	}

	/**
	 * Handles interactive mode for volume send status.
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
		foreach($this->core->manager->get_volumes(true) as $volume){
			$this->execute($volume->path, $volume->config, $url);
		}
		if($this->core->interactive){
			$this->core->pause("Operation done, press any key to back to menu.");
		} else {
			$this->core->echo("Operation done");
		}
		return true;
	}

	/**
	 * Send volume status to specified url.
	 * @param string $disk
	 * @param IniFile $volume_config
	 * @param string $url
	 * @return bool
	 */
	public function execute(string $disk, IniFile $volume_config, string $url) : bool {
		$database = $this->core->get_path("$disk/{$this->core->manager->path_volume_db}");
		$integrity = new VI($database, $disk, $this->core->get_system_type());
		if(\filesize($database) > $integrity->get_minimum_db_size()){
			$this->core->manager->log_error("Database \"$database\" is bigger than minimum database size, may generate slow performance");
		}
		if(!\file_exists($this->core->get_path("$disk/{$this->core->manager->path_volume_lock}")) && $this->core->is_writable($this->core->get_path("$disk/.Volume"))){
			$integrity->update_volume_info($volume_config);
		}
		$volume_trash_size = 0;
		$trash_folder = $integrity->get_trash_folder($disk);
		$this->core->process_files($trash_folder, function(string $file) use (&$volume_trash_size) : bool {
			$volume_trash_size += \filesize($file);
			return true;
		});
		$volume_info = [
			'device_computer_name' => $integrity->get_device_computer_name(),
			'device_encryption' => $integrity->get_device_encryption(),
			'device_model' => $integrity->get_device_model(),
			'device_serial' => $integrity->get_device_serial(),
			'device_size_free' => \disk_free_space($disk),
			'device_size_total' => \disk_total_space($disk),
			'device_technology' => $integrity->get_device_technology(),
			'device_type' => $integrity->get_device_type(),
			'device_hash_algorithm' => $integrity->get_device_hash_algorithm(),

			'volume_db_size' => \filesize($database),
			'volume_db_version' => $integrity->get_volume_db_version(),
			'volume_group' => $integrity->get_volume_group(),
			'volume_id' => $integrity->get_volume_id(),
			'volume_items_quantity' => $integrity->get_volume_items_quantity(),
			'volume_items_size' => $integrity->get_volume_size(),
			'volume_name' => $integrity->get_volume_name(),
			'volume_register_date' => $integrity->get_register_date(),
			'volume_trash_size' => $volume_trash_size,

			'action_on_corrupted' => $integrity->get_action_on_corrupted(),
			'curl_callback' => $integrity->get_curl_callback(),
			'data_order' => $integrity->get_data_order(),
			'data_order_by' => $integrity->get_data_order_by(),
			'deprecation_days' => $integrity->get_deprecation_days(),
			'follow_symlinks' => $integrity->get_follow_symlinks() ? 1 : 0,
			'update_validation_date_on_copy' => $integrity->get_update_validation_date_on_copy() ? 1 : 0,
			'is_original' => $integrity->get_is_original() ? 1 : 0,
			'last_validation_date' => $integrity->get_last_validation_date(),
			'last_validation_status' => $integrity->get_last_validation_status(),
			'max_allocation_size' => $integrity->get_max_allocation_size(),
			'minimum_db_size' => $integrity->get_minimum_db_size(),
			'reservation_size' => $integrity->get_reservation_size(),
			'trash_clean_after_days' => $integrity->get_trash_clean_after_days(),
			'windows_path_restriction' => $integrity->get_windows_path_restriction() ? 1 : 0,
		];
		$integrity->disconnect();
		$response = $this->core->manager->request->post($url, $volume_info, true);
		if($response['code'] == 200){
			if($this->core->json){
				$this->core->json(['error' => false, 'message' => "Disk: \"$disk\" URL:\"$url\" Status: Success"]);
			} else {
				$this->core->echo("Disk: \"$disk\" URL:\"$url\" Status: Success");
			}
		} else {
			if($this->core->json){
				$this->core->json([
					'error' => true,
					'message' => "Disk: \"$disk\" URL:\"$url\" Status: Failed",
					'response' => $response,
				]);
			} else {
				$this->core->echo("Disk: \"$disk\" URL:\"$url\" Status: Failed");
				$this->core->print($response);
			}
		}
		
		unset($volume_info, $volume_trash_size, $integrity, $url, $response);
		$this->core->manager->memory_clean();
		return true;
	}

}
?>