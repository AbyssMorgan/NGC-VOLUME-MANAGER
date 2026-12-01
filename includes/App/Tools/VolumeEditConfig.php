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
use App\Services\VolumeDictionary as VD;

/**
 * Class VolumeEditConfig
 * Edit volumes config.
 */
final class VolumeEditConfig extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume edit config';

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
	 * Executes the volume edit config process.
	 * @return false Always false.
	 */
	public function interactive() : false {
		while(true){
			$this->core->clear(true);
			$disk = $this->core->manager->select_volume("Volume: ", false, false);
			if($disk === false) break;

			$volume_config = $this->core->manager->get_volume_config($disk);

			$database = $this->core->get_path("$disk/{$this->core->manager->path_volume_db}");
			$integrity = new VI($database, $disk, $this->core->get_system_type());
			if(\filesize($database) > $integrity->get_minimum_db_size()){
				$this->core->manager->log_error("Database \"$database\" is bigger than minimum database size, may generate slow performance");
			}
			$integrity->update_volume_info($volume_config);

			while(true){
				$folders_data_table = [];
				$include_data_table = [];
				$exclude_data_table = [];
				$pad = \str_repeat("\x20", 4);

				$list = $this->core->get_path("$disk/.Volume/folders.lst");
				if(\file_exists($list)){
					$items = \file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
					foreach($items as $item){
						$folders_data_table[] = [$pad, "- $item"];
					}
				} else {
					$folders_data_table[] = [$pad, "- None (Required)"];
				}

				$list = $this->core->get_path("$disk/.Volume/include.lst");
				if(\file_exists($list)){
					$items = \file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
					foreach($items as $item){
						$include_data_table[] = [$pad, "- $item"];
					}
				} else {
					$include_data_table[] = [$pad, "- None (Optional)"];
				}

				$list = $this->core->get_path("$disk/.Volume/exclude.lst");
				if(\file_exists($list)){
					$items = \file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
					foreach($items as $item){
						$exclude_data_table[] = [$pad, "- $item"];
					}
				} else {
					$exclude_data_table[] = [$pad, "- None (Optional)"];
				}

				$data_table = [
					["[??] Volume ID:", $integrity->get_volume_id()],
					["[??] Volume register date:", $integrity->get_register_date()],
					["[V1] Volume group:", $integrity->get_volume_group()],
					["[V2] Volume name:", $integrity->get_volume_name()],
					["[D1] Device computer name:", $integrity->get_device_computer_name()],
					["[D2] Device model:", $integrity->get_device_model()],
					["[D3] Device serial:", $integrity->get_device_serial()],
					["[D4] Device technology:", $integrity->get_device_technology()],
					["[D5] Device type:", $integrity->get_device_type()],
					["[D6] Device encryption:", $integrity->get_device_encryption()],
					["[D7] Device hash algorithm:", VD::$device_hash_names[$integrity->get_device_hash_algorithm()]],
					["[C1] Action on corrupted:", $integrity->get_action_on_corrupted()],
					["[C2] cURL callback:", $integrity->get_curl_callback()],
					["[C3] Data order:", $integrity->get_data_order()],
					["[C4] Data order by:", $integrity->get_data_order_by()],
					["[C5] Checksum deprecation days:", $integrity->get_deprecation_days()],
					["[S1] Minimum database size:", $this->core->format_bytes($integrity->get_minimum_db_size(), 2, false)],
					["[S2] Reservation size:", $this->core->format_bytes($integrity->get_reservation_size(), 2, false)],
					["[S3] Max allocation size:", $this->core->format_bytes($integrity->get_max_allocation_size(), 2, false)],
					["[T1] Trash clean after days:", $integrity->get_trash_clean_after_days() > 0 ? $integrity->get_trash_clean_after_days() : 'Disabled'],
					["[T2] Follow symlinks:", $integrity->get_follow_symlinks() ? 'YES' : 'NO'],
					["[T3] Is original:", $integrity->get_is_original() ? 'YES' : 'NO'],
					["[T4] Windows path restriction:", $integrity->get_windows_path_restriction() ? 'YES' : 'NO'],
					["[T5] Update validation date on copy:", $integrity->get_update_validation_date_on_copy() ? 'YES' : 'NO'],
				];

				$this->core->clear(true);
				$this->core->echo("Config:");
				$this->core->print_data_table($this->core->get_data_table($data_table));
				$this->core->echo("[F1] folders.lst:");
				$this->core->print_data_table($this->core->get_data_table($folders_data_table));
				$this->core->echo("[??] include.lst:");
				$this->core->print_data_table($this->core->get_data_table($include_data_table));
				$this->core->echo("[??] exclude.lst:");
				$this->core->print_data_table($this->core->get_data_table($exclude_data_table));
				$this->core->echo();
				
				$attribute_id = $this->core->get_input("Config ID: ");
				if($this->core->manager->set_volume_attribute($disk, $attribute_id, $volume_config, $integrity)) break 1;
				continue 1;
			}
			$this->core->manager->memory_clean();
			$this->core->init_logs();
		}
		return false;
	}

}
?>