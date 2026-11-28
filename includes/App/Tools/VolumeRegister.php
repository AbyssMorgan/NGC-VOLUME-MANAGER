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
use App\Services\VolumeDictionary AS VD;
use App\Services\VolumeIntegrity as VI;

/**
 * Class VolumeRegister
 * Registers volumes in the system.
 */
final class VolumeRegister extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume register';
	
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
	 * Executes the volume registration process.
	 * @return bool True if successful, false otherwise.
	 */
	public function interactive() : bool {
		while(true){
			$disk = $this->core->get_input_folder("Disk/Path: ");
			if($disk === false) return false;
			$volume_folder = $this->core->get_path("$disk/.Volume");
			$volume_config = $this->core->get_path("$volume_folder/VolumeInfo.ini");
			if(!\file_exists($disk)){
				$this->core->echo("Disk \"$disk\" not exists");
				continue;
			}
			if(!\file_exists($volume_folder)){
				$this->core->mkdir($volume_folder);
			}
			if(\file_exists($volume_config)){
				$this->core->echo("Disk \"$disk\" is already registered");
				$ini = new IniFile($volume_config, true);
				$current_volume_id = $ini->get('volume_id');
				if(\strlen($current_volume_id) != 39){
					$new_volume_id = $this->core->manager->generate_volume_id($ini->get('name'), $ini->get('register_date'));
					$this->core->echo("Disk \"$disk\" update volume_id: \"$current_volume_id\" to \"$new_volume_id\"");
					$ini->update(['volume_id' => $new_volume_id], true);
				}
				continue;
			}
			break;
		}

		while(true){
			$data['group_name'] = $this->core->get_input("Volume group: ");
			if($data['group_name'] == '#') return false;
			$length = \strlen($data['group_name']);
			if($length < 3 || $length > 64){
				$this->core->echo("The value must be between 3 and 64 characters long.");
				continue;
			}
			break;
		}

		while(true){
			$data['name'] = $this->core->get_input("Volume name: ");
			if($data['name'] == '#') return false;
			$length = \strlen($data['name']);
			if($length < 3 || $length > 64){
				$this->core->echo("The value must be between 3 and 64 characters long.");
				continue;
			}
			break;
		}

		while(true){
			$this->core->echo();
			$this->core->echo("Hash algorithms:");
			$device_hash_keys = \array_keys(VD::$device_hash_names);
			foreach($device_hash_keys as $hash_id => $hash_code){
				$this->core->echo("$hash_id - ".VD::$device_hash_names[$hash_code]);
			}
			$this->core->echo();
			$index = $this->core->get_input("Hash algorithm: ");
			if($index == '#') return false;
			if(!isset($device_hash_keys[$index])) continue;
			$hash_algorithm = $device_hash_keys[$index];
			break;
		}

		while(true){
			$this->core->echo();
			$this->core->echo("Types:");
			foreach(VD::$disk_types as $type_id => $type_name){
				$this->core->echo("$type_id - $type_name");
			}
			$this->core->echo();
			$index = $this->core->get_input("Device type: ");
			if($index == '#') return false;
			if(!isset(VD::$disk_types[$index])) continue;
			$device_type = VD::$disk_types[$index];
			break;
		}

		while(true){
			$this->core->echo();
			$this->core->echo("Technologies:");
			foreach(VD::$disk_technologies as $type_id => $type_name){
				$this->core->echo("$type_id - $type_name");
			}
			$this->core->echo();
			$index = $this->core->get_input("Device technology: ");
			if($index == '#') return false;
			if(!isset(VD::$disk_technologies[$index])) continue;
			$device_technology = VD::$disk_technologies[$index];
			break;
		}

		while(true){
			$this->core->echo();
			$this->core->echo("Encryptions:");
			foreach(VD::$encryption_levels as $type_id => $type_name){
				$this->core->echo("$type_id - $type_name");
			}
			$this->core->echo();
			$index = $this->core->get_input("Device encryption: ");
			if($index == '#') return false;
			if(!isset(VD::$encryption_levels[$index])) continue;
			$device_encryption = VD::$encryption_levels[$index];
			break;
		}

		$this->core->echo();
		$reservation_size = $this->core->get_input_bytes_size("Reservation size: ");
		if($reservation_size === false) return false;

		$this->core->echo();
		$minimum_db_size = $this->core->get_input_bytes_size("Minimum database size: ");
		if($minimum_db_size === false) return false;

		$this->core->echo();
		$deprecation_days = $this->core->get_input_integer("Checksum deprecation days: ");
		if($deprecation_days === false) return false;

		while(true){
			$this->core->echo();
			$this->core->echo("Actions:");
			foreach(VD::$action_on_corrupted as $type_id => $type_name){
				$this->core->echo("$type_id - $type_name");
			}
			$this->core->echo();
			$index = $this->core->get_input("Action on corrupted: ");
			if($index == '#') return false;
			if(!isset(VD::$action_on_corrupted[$index])) continue;
			$action_on_corrupted = VD::$action_on_corrupted[$index];
			break;
		}

		$this->core->echo();
		$trash_clean_after_days = $this->core->get_input_integer("Trash clean after (days, 0 - disabled): ", 0);
		if($trash_clean_after_days === false) return false;

		$this->core->echo();
		$follow_symlinks = $this->core->get_confirm("Follow symlinks (Y/N): ");

		$this->core->echo();
		$is_original = $this->core->get_confirm("Is original (Y/N): ");

		$register_date = \date("Y-m-d H:i:s");
		$data['volume_id'] = $this->core->manager->generate_volume_id($data['name'], $register_date);

		$ini = new IniFile($volume_config, true);
		$ini->update($data, true);
		$this->core->echo("Save config in \"$volume_config\"");

		$database = $this->core->get_path("$disk/{$this->core->manager->path_volume_db}");
		$integrity = new VI($database, $disk, $this->core->get_system_type());
		$integrity->set_volume_db_version(VI::VOLUME_DRIVER_DB_VERSION);
		$integrity->update_volume_info($ini);

		$integrity->set_device_computer_name($this->core->get_computer_name());
		$integrity->set_device_model($disk_info->model ?? '');
		$integrity->set_device_serial($disk_info->serial ?? '');
		$integrity->set_device_technology($device_technology);
		$integrity->set_device_type($device_type);
		$integrity->set_device_hash_algorithm($hash_algorithm);
		$integrity->set_device_encryption($device_encryption);
		$integrity->set_action_on_corrupted($action_on_corrupted);
		$integrity->set_curl_callback('');
		$integrity->set_data_order('ASC');
		$integrity->set_data_order_by('path');
		$integrity->set_register_date($register_date);
		$integrity->set_last_validation_date('');
		$integrity->set_last_validation_status('');
		$integrity->set_deprecation_days($deprecation_days);
		$integrity->set_minimum_db_size($minimum_db_size);
		$integrity->set_reservation_size($reservation_size);
		$integrity->set_max_allocation_size(0);
		$integrity->set_trash_clean_after_days($trash_clean_after_days);
		$integrity->set_follow_symlinks($follow_symlinks);
		$integrity->set_is_original($is_original);
		$integrity->set_windows_path_restriction(true);
		$integrity->set_update_validation_date_on_copy(false);

		$integrity->disconnect();

		if($this->core->get_confirm("Do you want edit folders.lst (Y/N): ")){
			$this->core->manager->folders_editor($disk);
		}

		$this->core->manager->memory_clean();

		$this->core->pause("Operation done, press any key to back to menu");
		return false;
	}

}
?>