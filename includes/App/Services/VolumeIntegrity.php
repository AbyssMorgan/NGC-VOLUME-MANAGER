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

namespace App\Services;

use PDO;
use Exception;
use PDOException;
use NGC\Core\IniFile;
use App\Services\VolumeDictionary as VD;

/**
 * Manages the integrity and metadata of media items stored within a SQLite database,
 * associated with a specific disk volume.
 */
final class VolumeIntegrity {

	/**
	 * The path to the SQLite database file.
	 * @var string
	 */
	private string $database;

	/**
	 * The path to the disk volume this integrity manager is associated with.
	 * @var string
	 */
	private string $disk;

	/**
	 * The PDO database connection instance.
	 * @var PDO|null
	 */
	private ?PDO $db = null;

	/**
	 * The name of the table used to store database table versions.
	 * @var string
	 */
	private string $table_version;

	/**
	 * The name of the table used to store configuration key-value pairs.
	 * @var string
	 */
	private string $table_config;

	/**
	 * The name of the table used to store volume information.
	 * @var string
	 */
	private string $table_data;

	/**
	 * An internal cache to store the existence status of tables.
	 * @var array
	 */
	private array $tables = [];
	
	/**
	 * The volume database version
	 * @var string
	 */
	private ?int $volume_db_version = null;

	/**
	 * The id of the volume.
	 * @var string
	 */
	private ?string $volume_id = null;

	/**
	 * The name of the volume.
	 * @var string
	 */
	private ?string $volume_name = null;

	/**
	 * The group name of the volume.
	 * @var string
	 */
	private ?string $volume_group = null;

	/**
	 * The computer name associated with the device.
	 * @var string|null
	 */
	private ?string $device_computer_name = null;

	/**
	 * The encryption type of the device.
	 * @var string|null
	 */
	private ?string $device_encryption = null;

	/**
	 * The technology type of the device.
	 * @var string|null
	 */
	private ?string $device_technology = null;

	/**
	 * The type of the device.
	 * @var string|null
	 */
	private ?string $device_type = null;

	/**
	 * The device hash algorithm.
	 * @var string|null
	 */
	private ?string $device_hash_algorithm = null;

	/**
	 * The model of the device.
	 * @var string|null
	 */
	private ?string $device_model = null;

	/**
	 * The serial number of the device.
	 * @var string|null
	 */
	private ?string $device_serial = null;

	/**
	 * The action to take on corrupted files.
	 * @var string|null
	 */
	private ?string $action_on_corrupted = null;

	/**
	 * The cURL callback URL for notifications.
	 * @var string|null
	 */
	private ?string $curl_callback = null;

	/**
	 * The order direction for data retrieval (ASC/DESC).
	 * @var string|null
	 */
	private ?string $data_order = null;

	/**
	 * The column to order data by.
	 * @var string|null
	 */
	private ?string $data_order_by = null;

	/**
	 * The last validation date.
	 * @var string|null
	 */
	private ?string $last_validation_date = null;

	/**
	 * The last validation status.
	 * @var string|null
	 */
	private ?string $last_validation_status = null;

	/**
	 * The register date.
	 * @var string|null
	 */
	private ?string $register_date = null;

	/**
	 * The number of days after which items are considered deprecated.
	 * @var int|null
	 */
	private ?int $deprecation_days = null;

	/**
	 * The minimum size for the database file in bytes.
	 * @var int|null
	 */
	private ?int $minimum_db_size = null;

	/**
	 * The reservation size for the volume in bytes.
	 * @var int|null
	 */
	private ?int $reservation_size = null;

	/**
	 * The maximum allocation size for the volume in bytes.
	 * @var int|null
	 */
	private ?int $max_allocation_size = null;

	/**
	 * Flag indicating if the volume is original.
	 * @var bool|null
	 */
	private ?bool $is_original = null;

	/**
	 * Flag indicating if symbolic links should be followed.
	 * @var bool|null
	 */
	private ?bool $follow_symlinks = null;

	/**
	 * Flag indicating if update validation date after copy.
	 * @var bool|null
	 */
	private ?bool $update_validation_date_on_copy = null;

	/**
	 * Trash clean after days.
	 * @var bool|null
	 */
	private ?int $trash_clean_after_days = null;

	/**
	 * Flag indicating if Windows path restrictions should be applied.
	 * @var bool|null
	 */
	private ?bool $windows_path_restriction = null;

	/**
	 * Volume size in bytes.
	 * @var int
	 */
	private ?int $volume_size = null;

	/**
	 * System type.
	 * @var int
	 */
	private int $system_type;

	/**
	 * The volume driver database version.
	 * @const int
	 */
	public const int VOLUME_DRIVER_DB_VERSION = 2026100101;
	
	/**
	 * Default database size allocation.
	 * @const int
	 */
	public const int DEFAULT_SIZE_DATABASE = 8388608;

	/**
	 * Default reservation size.
	 * @const int
	 */
	public const int DEFAULT_SIZE_RESERVATION = 268435456;

	/**
	 * Integrity info checksum
	 * @var int
	 */
	public const int INFO_CHECKSUM = 0;

	/**
	 * Integrity info mime type.
	 * @var int
	 */
	public const int INFO_MIME_TYPE = 1;

	/**
	 * Integrity info size in bytes.
	 * @var int
	 */
	public const int INFO_SIZE = 2;

	/**
	 * Integrity info modification date.
	 * @var int
	 */
	public const int INFO_MODIFICATION_DATE = 3;

	/**
	 * Integrity info validation date.
	 * @var int
	 */
	public const int INFO_VALIDATION_DATE = 4;

	/**
	 * Integrity info id.
	 * @var int
	 */
	public const int INFO_ID = 5;

	/**
	 * Constructor for VolumeIntegrity.
	 * @param string $database The path to the SQLite database file.
	 * @param string $disk The path to the disk volume this integrity manager is associated with.
	 * @param int $system_type The system type.
	 */
	public function __construct(string $database, string $disk, int $system_type){
		$this->database = $database;
		$this->disk = $disk;
		$this->system_type = $system_type;
		$this->table_version = 'ngc_version';
		$this->table_config = 'ngc_config';
		$this->table_data = 'ngc_items';
		$this->connect();
	}

	/**
	 * Establishes a connection to the SQLite database.
	 * If the database file does not exist, it attempts to create it.
	 * Sets PDO error mode to exception and PRAGMA settings for performance.
	 * @return bool True if the connection was successful, false otherwise.
	 */
	public function connect() : bool {
		if(!\file_exists($this->database)){
			if(!$this->create()) return false;
		}
		try {
			$this->db = new PDO("sqlite:$this->database");
			$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$this->migrate();
			
			$this->minimum_db_size = \intval($this->get_value('MINIMUM_DB_SIZE', \strval(self::DEFAULT_SIZE_DATABASE)));
			$this->db = null;
			$this->allocate();

			$this->db = new PDO("sqlite:$this->database");
			$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$this->db->exec('PRAGMA journal_mode = MEMORY;');
			$this->db->exec('PRAGMA synchronous = OFF;');

			$values = $this->get_values();

			$this->volume_db_version = isset($values['VOLUME_DB_VERSION']) ? \intval($values['VOLUME_DB_VERSION']) : 1;
			$this->volume_id = $values['VOLUME_ID'] ?? null;
			$this->volume_name = $values['VOLUME_NAME'] ?? null;
			$this->volume_group = $values['VOLUME_GROUP'] ?? null;
			$this->device_computer_name = $values['DEVICE_COMPUTER_NAME'] ?? null;
			$this->device_encryption = $values['DEVICE_ENCRYPTION'] ?? null;
			$this->device_technology = $values['DEVICE_TECHNOLOGY'] ?? null;
			$this->device_hash_algorithm = $values['DEVICE_HASH_ALGORITHM'] ?? null;
			$this->device_type = $values['DEVICE_TYPE'] ?? null;
			$this->device_model = $values['DEVICE_MODEL'] ?? null;
			$this->device_serial = $values['DEVICE_SERIAL'] ?? null;
			$this->action_on_corrupted = $values['ACTION_ON_CORRUPTED'] ?? null;
			$this->curl_callback = $values['CURL_CALLBACK'] ?? null;
			$this->data_order = $values['DATA_ORDER'] ?? null;
			$this->data_order_by = $values['DATA_ORDER_BY'] ?? null;
			$this->last_validation_date = $values['LAST_VALIDATION_DATE'] ?? null;
			$this->last_validation_status = $values['LAST_VALIDATION_STATUS'] ?? null;
			$this->register_date = $values['REGISTER_DATE'] ?? null;
			$this->deprecation_days = isset($values['DEPRECATION_DAYS']) ? \intval($values['DEPRECATION_DAYS']) : null;
			$this->minimum_db_size = isset($values['MINIMUM_DB_SIZE']) ? \intval($values['MINIMUM_DB_SIZE']) : null;
			$this->reservation_size = isset($values['RESERVATION_SIZE']) ? \intval($values['RESERVATION_SIZE']) : null;
			$this->max_allocation_size = isset($values['MAX_ALLOCATION_SIZE']) ? \intval($values['MAX_ALLOCATION_SIZE']) : null;
			$this->is_original = isset($values['IS_ORIGINAL']) ? ($values['IS_ORIGINAL'] == 'YES') : null;
			$this->follow_symlinks = isset($values['FOLLOW_SYMLINKS']) ? ($values['FOLLOW_SYMLINKS'] == 'YES') : null;
			$this->update_validation_date_on_copy = isset($values['UPDATE_VALIDATION_DATE_ON_COPY']) ? ($values['UPDATE_VALIDATION_DATE_ON_COPY'] == 'YES') : null;
			$this->trash_clean_after_days = isset($values['TRASH_CLEAN_AFTER_DAYS']) ? \intval($values['TRASH_CLEAN_AFTER_DAYS']) : null;
			$this->windows_path_restriction = isset($values['WINDOWS_PATH_RESTRICTION']) ? ($values['WINDOWS_PATH_RESTRICTION'] == 'YES') : null;

			return true;
		}
		catch(PDOException $e){
			echo "Failed open sqlite database \"$this->database\"\r\n";
			echo $e->getMessage()."\r\n";
			return false;
		}
	}

	/**
	 * Disconnects from the SQLite database by setting the PDO object to null.
	 */
	public function disconnect() : void {
		$this->db = null;
		$this->volume_db_version = null;
	}

	/**
	 * Escapes the disk path from a given full path, standardizing directory separators to forward slashes.
	 * @param string $path The full path to escape.
	 * @return string The escaped path relative to the disk.
	 */
	public function container_escape(string $path) : string {
		return \str_ireplace(["$this->disk\\", "$this->disk/", "\\"], ["", "", "/"], $path);
	}

	/**
	 * Inserts a media item's metadata in the database.
	 * @param string $relative_path The relative path of the media item.
	 * @param array $values An associative array of values to set (e.g., 'checksum', 'size', 'modification_date', 'validation_date').
	 * @return bool True if the operation was successful, false if the database is not connected.
	 */
	public function insert(string $relative_path, array $values = []) : bool {
		return $this->set_in_db(false, $relative_path, $values);
	}

	/**
	 * Update a media item's metadata in the database.
	 * @param string $relative_path The relative path of the media item.
	 * @param array $values An associative array of values to set (e.g., 'checksum', 'size', 'modification_date', 'validation_date').
	 * @param ?int $previous_file_size Previous file size.
	 * @return bool True if the operation was successful, false if the database is not connected.
	 */
	public function update(string $relative_path, array $values, ?int $previous_file_size = null) : bool {
		return $this->set_in_db(true, $relative_path, $values, $previous_file_size);
	}

	/**
	 * Deletes one or more media items from the database and the internal data array.
	 * @param string|array $items The relative path(s) of the media item(s) to unset.
	 * @return bool True if the operation was successful, false if the database is not connected.
	 */
	public function unset(string|array $items, int $chunk_size = 1000) : bool {
		if(\is_null($this->db)) return false;
		if(!\is_array($items)){
			$items = [$items];
		}
		$chunk_size = 1000;
		foreach(\array_chunk($items, $chunk_size) as $chunk){
			$placeholders = \implode(',', \array_fill(0, \count($chunk), '?'));
			$query = $this->db->prepare("DELETE FROM `$this->table_data` WHERE `path` IN ($placeholders)");
			$query->execute($chunk);
		}
		$this->set_volume_size($this->count_volume_size());
		return true;
	}

	/**
	 * Deletes media item by id.
	 * @param $id Element id.
	 * @return bool True if the operation was successful, false if the database is not connected.
	 */
	public function delete(int $id) : bool {
		if(\is_null($this->db)) return false;
		$query = $this->db->prepare("DELETE FROM `$this->table_data` WHERE `id` = :id");
		$query->execute([':id' => $id]);
		return true;
	}

	/**
	 * Renames the path of a media item in the database.
	 * @param string $path_input The current relative path of the media item.
	 * @param string $path_output The new relative path for the media item.
	 * @return bool True if the rename operation was successful, false otherwise.
	 */
	public function rename(string $path_input, string $path_output) : bool {
		if(\is_null($this->db)) return false;
		$stmt = $this->db->prepare("UPDATE `$this->table_data` SET `path` = :path_output WHERE `path` = :path_input");
		$stmt->bindValue(':path_input', $path_input);
		$stmt->bindValue(':path_output', $path_output);
		return $stmt->execute();
	}

	/**
	 * Defragments the data table by re-assigning sequential IDs and updating the sequence.
	 * This can help optimize database size and query performance.
	 * @return bool True if defragmentation was successful, false if the database is not connected.
	 */
	public function defragment() : bool {
		if(\is_null($this->db)) return false;
		$id = 1;
		$offset = 0;
		$this->db->beginTransaction();
		do {
			$stmt = $this->db->prepare("SELECT `id` FROM `$this->table_data` ORDER BY `id` ASC LIMIT 50000 OFFSET $offset");
			$stmt->execute();
			$items = $stmt->fetchAll(PDO::FETCH_COLUMN);
			foreach($items as $item){
				if($id != $item){
					$update = $this->db->prepare("UPDATE `$this->table_data` SET `id` = :new_id WHERE `id` = :old_id");
					$update->execute([
						':new_id' => $id,
						':old_id' => $item,
					]);
				}
				$id++;
			}
			$offset += \count($items);
		} while(\count($items) > 0);
		$this->db->commit();
		$stmt = $this->db->query("SELECT MAX(`id`) as `max_id` FROM `$this->table_data`");
		$max_id = $stmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0;
		$next_id = $max_id + 1;
		$this->db->exec("UPDATE `sqlite_sequence` SET `seq` = $next_id WHERE `name` = '$this->table_data'");
		return true;
	}

	/**
	 * Gets real volume items quantity from database.
	 * @return int Volume items quantity.
	 */
	public function get_volume_items_quantity() : int {
		if(\is_null($this->db)) return 0;
		$result = $this->db->query("SELECT COUNT(`id`) AS `quantity` FROM `$this->table_data`", PDO::FETCH_OBJ);
		return $result->fetch()->quantity ?? 0;
	}

	/**
	 * Auto update volume info in database
	 * @param IniFile $volume_config Volume information
	 * @return bool True if operation was successful, false otherwise.
	 */
	public function update_volume_info(IniFile $volume_config) : bool {
		if(\is_null($this->db)) return false;
		$force_update = false;
		$save = false;
		if(self::VOLUME_DRIVER_DB_VERSION !== $this->volume_db_version){
			$previous_version = $this->volume_db_version ?? 1;

			if($previous_version < 2026041301){
				$this->db->query("DELETE FROM `$this->table_config` WHERE `name` IN ('VOLUME_DEV_TYPE', 'VOLUME_DEV_TECH', 'VOLUME_DEV_ENCRYPTION', 'VOLUME_COMPUTER_NAME')");
				$this->db->query("DELETE FROM `$this->table_config` WHERE `name` LIKE 'NGC_VM_%'");

				$disk_info = $this->get_disk_info($this->disk);

				$this->set_device_computer_name($volume_config->get('NGC_VM_DEVICE_COMPUTER_NAME', $volume_config->get('computer_name', '')));
				$this->set_device_model($disk_info->model ?? '');
				$this->set_device_serial($disk_info->serial ?? '');
				$this->set_device_technology($volume_config->get('NGC_VM_DEVICE_TECHNOLOGY', $volume_config->get('dev_tech', '')));
				$this->set_device_type($volume_config->get('NGC_VM_DEVICE_TYPE', $volume_config->get('dev_type', '')));
				$this->set_device_encryption($volume_config->get('NGC_VM_DEVICE_ENCRYPTION', $volume_config->get('dev_encryption', '')));
				$this->set_action_on_corrupted($volume_config->get('NGC_VM_ACTION_ON_CORRUPTED', $volume_config->get('action_on_corrupted', 'report')));
				$this->set_data_order($volume_config->get('NGC_VM_DATA_ORDER', $volume_config->get('data_order', 'ASC')));
				$this->set_data_order_by($volume_config->get('NGC_VM_DATA_ORDER_BY', $volume_config->get('data_order_by', 'path')));
				$this->set_deprecation_days($volume_config->get('NGC_VM_DEPRECATION_DAYS', $volume_config->get('deprecation_days', 365)));
				$this->set_minimum_db_size($volume_config->get('NGC_VM_MINIMUM_DB_SIZE', $volume_config->get('minimum_db_size', self::DEFAULT_SIZE_DATABASE)));
				$this->set_reservation_size($volume_config->get('NGC_VM_RESERVATION_SIZE', $volume_config->get('reservation_size', self::DEFAULT_SIZE_RESERVATION)));
				$this->set_max_allocation_size($volume_config->get('NGC_VM_MAX_ALLOCATION_SIZE', 0));
				$this->set_follow_symlinks($volume_config->get('NGC_VM_FOLLOW_SYMLINKS', $volume_config->get('follow_symlinks', false)));
				$this->set_is_original($volume_config->get('NGC_VM_IS_ORIGINAL', $volume_config->get('is_original', true)));
				$this->set_windows_path_restriction($volume_config->get('NGC_VM_WINDOWS_PATH_RESTRICTION', true));

				$volume_config->unset([
					'NGC_VM_IS_ORIGINAL',
					'NGC_VM_DEVICE_COMPUTER_NAME',
					'NGC_VM_DEVICE_MODEL',
					'NGC_VM_DEVICE_SERIAL',
					'NGC_VM_DEVICE_ENCRYPTION',
					'NGC_VM_DEVICE_TECHNOLOGY',
					'NGC_VM_DEVICE_TYPE',
					'NGC_VM_READ_ONLY',
					'NGC_VM_USE_CUSTOM_TRASH',
					'NGC_VM_ADD_DATE_TO_TRASH',
					'NGC_VM_MINIMUM_DB_SIZE',
					'NGC_VM_FOLLOW_SYMLINKS',
					'NGC_VM_DATA_ORDER',
					'NGC_VM_DATA_ORDER_BY',
					'NGC_VM_WINDOWS_PATH_RESTRICTION',
					'NGC_VM_MAX_ALLOCATION_SIZE',
					'NGC_VM_RESERVATION_SIZE',
					'NGC_VM_DEPRECATION_DAYS',
					'NGC_VM_ACTION_ON_CORRUPTED',
					'deprecation_days',
					'action_on_corrupted',
					'data_order',
					'reservation_size',
					'data_order_by',
					'follow_symlinks',
					'minimum_db_size',
					'computer_name',
					'virtual',
					'add_date_to_trash',
					'use_custom_trash',
					'dev_encryption',
					'dev_tech',
					'dev_type',
				]);
				$save = true;
			}
			if($previous_version < 2026042101){
				$this->set_register_date($volume_config->get('register_date'));
				
				$volume_config->unset([
					'register_date',
				]);
				$save = true;
			}
			if($previous_version < 2026061901){
				$volume_config->unset([
					'ADD_DATE_TO_TRASH',
					'USE_CUSTOM_TRASH',
				]);
				$save = true;
			}
			if($previous_version < 2026100101){
				$this->set_device_hash_algorithm(VD::HASH_ALGORITHM_DEFAULT);
			}

			if($save){
				$volume_config->save();
			}

			$this->set_volume_db_version(self::VOLUME_DRIVER_DB_VERSION);
			$force_update = true;
		}
		if($force_update || $volume_config->get('volume_id') !== $this->volume_id){
			$this->set_volume_id($volume_config->get('volume_id'));
		}
		if($force_update || $volume_config->get('name') !== $this->volume_name){
			$this->set_volume_name($volume_config->get('name'));
		}
		if($force_update || $volume_config->get('group_name') !== $this->volume_group){
			$this->set_volume_group($volume_config->get('group_name'));
		}
		if($force_update || $volume_config->get('NGC_VM_CURL_CALLBACK') !== $this->curl_callback){
			$this->set_curl_callback($volume_config->get('NGC_VM_CURL_CALLBACK', ''));
		}
		if(empty($this->get_device_serial()) || empty($this->get_device_model())){
			$disk_info = $this->get_disk_info($this->disk);
			$this->set_device_model($disk_info->model ?? '');
			$this->set_device_serial($disk_info->serial ?? '');
		}
		return true;
	}

	/**
	 * Gets volume usage size in bytes
	 * @return int Volume size in bytes
	 */
	public function get_volume_size() : int {
		if(!\is_null($this->volume_size)) return $this->volume_size;
		$this->set_volume_size($this->count_volume_size());
		return $this->volume_size;
	}

	/**
	 * Gets the volume database version.
	 * @return int The volume database version, or 0 if not set.
	 */
	public function get_volume_db_version() : int {
		return $this->volume_db_version ?? 0;
	}

	/**
	 * Sets the volume version
	 * @param int $value The volume ID to set.
	 * @return void
	 */
	public function set_volume_db_version(int $value) : void {
		$this->volume_db_version = $value;
		$this->set_value('VOLUME_DB_VERSION', \strval($value));
	}

	/**
	 * Gets the volume ID.
	 * @return string|null The volume ID, or null if not set.
	 */
	public function get_volume_id() : ?string {
		return $this->volume_id;
	}

	/**
	 * Gets the volume name.
	 * @return string The volume name, or 'Unknown' if not set.
	 */
	public function get_volume_name() : string {
		return $this->volume_name ?? 'Unknown';
	}

	/**
	 * Sets the volume name.
	 * @param string $value The volume name to set.
	 * @return void
	 */
	public function set_volume_name(string $value) : void {
		$this->volume_name = $value;
		$this->set_value('VOLUME_NAME', $value);
	}

	/**
	 * Gets the volume group.
	 * @return string The volume group, or 'Unknown' if not set.
	 */
	public function get_volume_group() : string {
		return $this->volume_group ?? 'Unknown';
	}

	/**
	 * Sets the volume group.
	 * @param string $value The volume group to set.
	 * @return void
	 */
	public function set_volume_group(string $value) : void {
		$this->volume_group = $value;
		$this->set_value('VOLUME_GROUP', $value);
	}

	/**
	 * Gets the device computer name.
	 * @return string The device computer name, or 'Unknown' if not set.
	 */
	public function get_device_computer_name() : string {
		return $this->device_computer_name ?? 'Unknown';
	}

	/**
	 * Sets the device computer name.
	 * @param string $value The device computer name to set.
	 * @return void
	 */
	public function set_device_computer_name(string $value) : void {
		$this->device_computer_name = $value;
		$this->set_value('DEVICE_COMPUTER_NAME', $value);
	}

	/**
	 * Gets the device encryption type.
	 * @return string The device encryption type, or 'None' if not set.
	 */
	public function get_device_encryption() : string {
		return $this->device_encryption ?? 'None';
	}

	/**
	 * Sets the device encryption type.
	 * @param string $value The device encryption type to set (must be 'None', 'LEVEL 1', 'LEVEL 2', or 'LEVEL 3').
	 * @return bool True if the value was valid and set, false otherwise.
	 */
	public function set_device_encryption(string $value) : bool {
		if(!\in_array($value, VD::$encryption_levels)) return false;
		$this->device_encryption = $value;
		$this->set_value('DEVICE_ENCRYPTION', $value);
		return true;
	}

	/**
	 * Gets the device technology.
	 * @return string The device technology, or 'Unknown' if not set.
	 */
	public function get_device_technology() : string {
		return $this->device_technology ?? 'Unknown';
	}

	/**
	 * Sets the device technology.
	 * @param string $value The device technology to set (must be 'M.2', 'SSD', 'HDD', or 'FLASH').
	 * @return bool True if the value was valid and set, false otherwise.
	 */
	public function set_device_technology(string $value) : bool {
		if(!\in_array($value, VD::$disk_technologies)) return false;
		$this->device_technology = $value;
		$this->set_value('DEVICE_TECHNOLOGY', $value);
		return true;
	}

	/**
	 * Gets the device model.
	 * @return string The device model, or empty string if not set.
	 */
	public function get_device_model() : string {
		return $this->device_model ?? '';
	}

	/**
	 * Sets the device model.
	 * @param string $value The device model to set.
	 * @return void
	 */
	public function set_device_model(string $value) : void {
		$this->device_model = $value;
		$this->set_value('DEVICE_MODEL', $value);
	}

	/**
	 * Gets the device type.
	 * @return string The device type, or 'Unknown' if not set.
	 */
	public function get_device_type() : string {
		return $this->device_type ?? 'Unknown';
	}

	/**
	 * Gets the device hash algorithm.
	 * @return string The hash algorithm, or 'Unknown' if not set.
	 */
	public function get_device_hash_algorithm() : string {
		return $this->device_hash_algorithm ?? VD::HASH_ALGORITHM_DEFAULT;
	}

	/**
	 * Sets the device type.
	 * @param string $value The device type to set (must be 'Internal', 'External', or 'File').
	 * @return bool True if the value was valid and set, false otherwise.
	 */
	public function set_device_type(string $value) : bool {
		if(!\in_array($value, VD::$disk_types)) return false;
		$this->device_type = $value;
		$this->set_value('DEVICE_TYPE', $value);
		return true;
	}

	/**
	 * Sets the device hash algorithm.
	 * @param string $value The hash algorithm to set.
	 * @return bool True if the value was valid and set, false otherwise.
	 */
	public function set_device_hash_algorithm(string $value) : bool {
		if(!\in_array($value, \array_keys(VD::$device_hash_names))) return false;
		$this->device_hash_algorithm = $value;
		$this->set_value('DEVICE_HASH_ALGORITHM', $value);
		return true;
	}

	/**
	 * Gets the device serial number.
	 * @return string The device serial number, or empty string if not set.
	 */
	public function get_device_serial() : string {
		return $this->device_serial ?? '';
	}

	/**
	 * Sets the device serial number.
	 * @param string $value The device serial number to set.
	 * @return void
	 */
	public function set_device_serial(string $value) : void {
		$this->device_serial = $value;
		$this->set_value('DEVICE_SERIAL', $value);
	}

	/**
	 * Gets the action to take on corrupted files.
	 * @return string The action on corrupted files, or 'report' if not set.
	 */
	public function get_action_on_corrupted() : string {
		return $this->action_on_corrupted ?? 'report';
	}

	/**
	 * Sets the action to take on corrupted files.
	 * @param string $value The action to set (must be 'report', 'update', or 'trash').
	 * @return bool True if the value was valid and set, false otherwise.
	 */
	public function set_action_on_corrupted(string $value) : bool {
		if(!\in_array($value, VD::$action_on_corrupted)) return false;
		$this->action_on_corrupted = $value;
		$this->set_value('ACTION_ON_CORRUPTED', $value);
		return true;
	}

	/**
	 * Gets the cURL callback URL.
	 * @return string The cURL callback URL, or empty string if not set.
	 */
	public function get_curl_callback() : string {
		return $this->curl_callback ?? '';
	}

	/**
	 * Sets the cURL callback URL.
	 * @param string $value The cURL callback URL to set.
	 * @return void
	 */
	public function set_curl_callback(string $value) : void {
		$this->curl_callback = $value;
		$this->set_value('CURL_CALLBACK', $value);
	}

	/**
	 * Gets the data order direction.
	 * @return string The data order direction, or 'ASC' if not set.
	 */
	public function get_data_order() : string {
		return \strtoupper($this->data_order ?? 'ASC');
	}

	/**
	 * Sets the data order direction.
	 * @param string $value The data order direction to set (must be 'ASC' or 'DESC').
	 * @return bool True if the value was valid and set, false otherwise.
	 */
	public function set_data_order(string $value) : bool {
		$value = \strtoupper($value);
		if(!\in_array($value, VD::$order_types)) return false;
		$this->data_order = $value;
		$this->set_value('DATA_ORDER', $value);
		return true;
	}

	/**
	 * Gets the column to order data by.
	 * @return string The column to order by, or 'path' if not set.
	 */
	public function get_data_order_by() : string {
		return $this->data_order_by ?? 'path';
	}

	/**
	 * Sets the column to order data by.
	 * @param string $value The column to order by (must be one of: 'id', 'path', 'checksum', 'mime_type', 'size', 'modification_date', 'validation_date').
	 * @return bool True if the value was valid and set, false otherwise.
	 */
	public function set_data_order_by(string $value) : bool {
		if(!\in_array($value, VD::$order_columns)) return false;
		$this->data_order_by = $value;
		$this->set_value('DATA_ORDER_BY', $value);
		return true;
	}

	/**
	 * Gets the last validation date.
	 * @return string The last validation date, or null string if not set.
	 */
	public function get_last_validation_date() : ?string {
		return $this->last_validation_date;
	}

	/**
	 * Sets the last validation date.
	 * @param string $value The last validation date to set.
	 * @return void
	 */
	public function set_last_validation_date(string $value) : void {
		$this->last_validation_date = $value;
		$this->set_value('LAST_VALIDATION_DATE', $value);
	}

	/**
	 * Gets the last validation status.
	 * @return string The last validation status, or null string if not set.
	 */
	public function get_last_validation_status() : ?string {
		return $this->last_validation_status;
	}

	/**
	 * Sets the last validation status.
	 * @param string $value The last validation status to set.
	 * @return void
	 */
	public function set_last_validation_status(string $value) : void {
		$this->last_validation_status = $value;
		$this->set_value('LAST_VALIDATION_STATUS', $value);
	}

	/**
	 * Gets the register date.
	 * @return string The register date, or null string if not set.
	 */
	public function get_register_date() : ?string {
		return $this->register_date;
	}

	/**
	 * Sets the register date.
	 * @param string $value The register date to set.
	 * @return void
	 */
	public function set_register_date(string $value) : void {
		$this->register_date = $value;
		$this->set_value('REGISTER_DATE', $value);
	}

	/**
	 * Gets the number of deprecation days.
	 * @return int The number of deprecation days, or 365 if not set.
	 */
	public function get_deprecation_days() : int {
		return $this->deprecation_days ?? 365;
	}

	/**
	 * Sets the number of deprecation days.
	 * @param int $value The number of deprecation days to set.
	 * @return void
	 */
	public function set_deprecation_days(int $value) : void {
		$this->deprecation_days = $value;
		$this->set_value('DEPRECATION_DAYS', \strval($value));
	}

	/**
	 * Gets the minimum database size.
	 * @return int The minimum database size in bytes, or the default size if not set.
	 */
	public function get_minimum_db_size() : int {
		return $this->minimum_db_size ?? self::DEFAULT_SIZE_DATABASE;
	}

	/**
	 * Sets the minimum database size.
	 * @param int $value The minimum database size in bytes to set.
	 * @return void
	 */
	public function set_minimum_db_size(int $value) : void {
		$this->minimum_db_size = $value;
		$this->set_value('MINIMUM_DB_SIZE', \strval($value));
	}

	/**
	 * Gets the reservation size.
	 * @return int The reservation size in bytes, or the default reservation size if not set.
	 */
	public function get_reservation_size() : int {
		return $this->reservation_size ?? self::DEFAULT_SIZE_RESERVATION;
	}

	/**
	 * Sets the reservation size.
	 * @param int $value The reservation size in bytes to set.
	 * @return void
	 */
	public function set_reservation_size(int $value) : void {
		$this->reservation_size = $value;
		$this->set_value('RESERVATION_SIZE', \strval($value));
	}
	
	/**
	 * Gets the maximum allocation size.
	 * @return int The maximum allocation size in bytes, or 0 if not set.
	 */
	public function get_max_allocation_size() : int {
		return $this->max_allocation_size ?? 0;
	}

	/**
	 * Sets the maximum allocation size.
	 * @param int $value The maximum allocation size in bytes to set.
	 * @return void
	 */
	public function set_max_allocation_size(int $value) : void {
		$this->max_allocation_size = $value;
		$this->set_value('MAX_ALLOCATION_SIZE', \strval($value));
	}

	/**
	 * Gets whether the volume is original.
	 * @return bool True if the volume is original, or true if not set.
	 */
	public function get_is_original() : bool {
		return $this->is_original ?? true;
	}

	/**
	 * Sets whether the volume is original.
	 * @param bool $toggle True to mark as original, false otherwise.
	 * @return void
	 */
	public function set_is_original(bool $toggle) : void {
		$this->is_original = $toggle;
		$this->set_value('IS_ORIGINAL', $toggle ? 'YES' : 'NO');
	}

	/**
	 * Gets whether symbolic links should be followed.
	 * @return bool True if symbolic links should be followed, or false if not set.
	 */
	public function get_follow_symlinks() : bool {
		return $this->follow_symlinks ?? false;
	}

	/**
	 * Sets whether symbolic links should be followed.
	 * @param bool $toggle True to follow symlinks, false otherwise.
	 * @return void
	 */
	public function set_follow_symlinks(bool $toggle) : void {
		$this->follow_symlinks = $toggle;
		$this->set_value('FOLLOW_SYMLINKS', $toggle ? 'YES' : 'NO');
	}

	/**
	 * Gets information on whether the validation date should be updated after the file is copied.
	 * @return bool
	 */
	public function get_update_validation_date_on_copy() : bool {
		return $this->update_validation_date_on_copy ?? false;
	}

	/**
	 * Sets information on whether the validation date should be updated after a file is copied
	 * @param bool $toggle
	 * @return void
	 */
	public function set_update_validation_date_on_copy(bool $toggle) : void {
		$this->update_validation_date_on_copy = $toggle;
		$this->set_value('UPDATE_VALIDATION_DATE_ON_COPY', $toggle ? 'YES' : 'NO');
	}

	/**
	 * Gets trash clean after days.
	 * @return int Days for trash clean or 0 if is disabled.
	 */
	public function get_trash_clean_after_days() : int {
		return $this->trash_clean_after_days ?? 0;
	}

	/**
	 * Sets trash clean after days.
	 * @param int $days Days for trash clean or 0 if is disabled.
	 * @return void
	 */
	public function set_trash_clean_after_days(int $days = 0) : void {
		$this->trash_clean_after_days = $days;
		$this->set_value('TRASH_CLEAN_AFTER_DAYS', (string)$days);
	}

	/**
	 * Gets whether Windows path restrictions should be applied.
	 * @return bool True if Windows path restrictions should be applied, or true if not set.
	 */
	public function get_windows_path_restriction() : bool {
		return $this->windows_path_restriction ?? true;
	}

	/**
	 * Sets whether Windows path restrictions should be applied.
	 * @param bool $toggle True to apply restrictions, false otherwise.
	 * @return void
	 */
	public function set_windows_path_restriction(bool $toggle) : void {
		$this->windows_path_restriction = $toggle;
		$this->set_value('WINDOWS_PATH_RESTRICTION', $toggle ? 'YES' : 'NO');
	}

	/**
	 * Gets integrity file size.
	 * @return int Integrity file size.
	 */
	public function get_file_size() : int {
		if(\is_null($this->database)) return 0;
		$size = \filesize($this->database);
		if($size === false) return 0;
		return $size;
	}

	/**
	 * Process all media items from the data table in the database.
	 * @param callable $callback Callback called when process item function(string $relative_path, array $file_meta)
	 * @return bool True if successful, false otherwise.
	 */
	public function process_items(callable $callback) : bool {
		if(\is_null($this->db)) return false;
		$order_by = $this->get_data_order_by();
		$order = $this->get_data_order();
		if(!\in_array($order_by, VD::$order_columns)){
			throw new Exception("Invalid order by value");
		}
		if(!\in_array($order, VD::$order_types)){
			throw new Exception("Invalid order value");
		}
		$items = $this->db->query("SELECT * FROM `$this->table_data` ORDER BY `$order_by` $order", PDO::FETCH_OBJ);
		foreach($items as $item){
			$callback($item->path, [
				self::INFO_CHECKSUM => $item->checksum,
				self::INFO_MIME_TYPE => $item->mime_type,
				self::INFO_SIZE => $item->size,
				self::INFO_MODIFICATION_DATE => $item->modification_date,
				self::INFO_VALIDATION_DATE => $item->validation_date,
				self::INFO_ID => $item->id,
			]);
		}
		return true;
	}

	/**
	 * Get volume trash folder.
	 * @param mixed $path Volume path.
	 * @return string|null Trash folder path or null.
	 */
	public function get_trash_folder(?string $path) : ?string {
		if(\is_null($path)) return null;
		$date = \date("Y-m-d H_i_s");
		return $this->get_path("$path/.Trash/$date");
	}

	/**
	 * Converts a path to use the correct directory separator for the current operating system.
	 * @param string $path The path to convert.
	 * @return string The converted path.
	 */
	public function get_path(string $path) : string {
		return \str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $path);
	}

	/**
	 * Creates the SQLite database and structure.
	 * Sets PRAGMA journal_mode to MEMORY and PRAGMA synchronous to OFF for performance.
	 * @return bool True if the database and table were created successfully, false otherwise.
	 */
	private function create() : bool {
		try {
			$this->db = new PDO("sqlite:$this->database");
			$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$this->db->exec('PRAGMA journal_mode = MEMORY;');
			$this->db->exec('PRAGMA synchronous = OFF;');
			$this->migrate();
			$this->db = null;
			$this->allocate();
		}
		catch(Exception $e){
			echo "Failed create sqlite database \"$this->database\"\r\n";
			echo $e->getMessage()."\r\n";
			return false;
		}
		return true;
	}

	/**
	 * Internal function for check if database table exists.
	 * @param string $table_name database table name.
	 * @return bool
	 */
	private function table_exists(string $table_name) : bool{
		$stmt = $this->db->prepare("SELECT `name` FROM `sqlite_master` WHERE `type` = 'table' AND `name` = :table LIMIT 1");
		$stmt->bindValue(':table', $table_name, PDO::PARAM_STR);
		$stmt->execute();
		return $stmt->fetchColumn() !== false;
	}

	/**
	 * Internal function for migrate database
	 * @return void
	 */
	private function migrate() : void {
		if(!$this->table_exists($this->table_version)){
			$this->db->query("CREATE TABLE IF NOT EXISTS `$this->table_version` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `table_name` TEXT NOT NULL, `version` INTEGER NOT NULL DEFAULT 0)");
			$this->tables[$this->table_version] = true;
		}

		$version = $this->get_version($this->table_config, false);
		if($version < 1){
			$this->db->query("CREATE TABLE IF NOT EXISTS `$this->table_config` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `name` TEXT DEFAULT NULL, `value` TEXT DEFAULT NULL)");
			$this->set_version($this->table_config, 1);
			$this->tables[$this->table_config] = true;
		}

		if($this->table_exists('media_items')){
			$this->db->query("ALTER TABLE `media_items` ADD COLUMN `mime_type` TEXT");
			$this->db->query("ALTER TABLE `media_items` RENAME TO `ngc_items`");
			$this->set_version($this->table_data, 1);
			$this->tables[$this->table_data] = true;
		}

		$version = $this->get_version($this->table_data, false);
		if($version < 1){
			$this->db->query("CREATE TABLE IF NOT EXISTS `$this->table_data` (`id` INTEGER NOT NULL, `path` TEXT, `checksum` TEXT, `size` INTEGER, `modification_date` INTEGER, `validation_date` INTEGER, `mime_type` TEXT, PRIMARY KEY(`id` AUTOINCREMENT))");
			$this->set_version($this->table_data, 1);
			$this->tables[$this->table_data] = true;
		}
	}

	/**
	 * Get disk model and serial number.
	 * @param string $path Volume path.
	 * @return object
	 */
	private function get_disk_info(string $path) : object {
		switch($this->system_type){
			case SYSTEM_TYPE_WINDOWS: return $this->get_disk_info_windows($path);
			case SYSTEM_TYPE_LINUX: return $this->get_disk_info_linux($path);
			case SYSTEM_TYPE_MACOS: return $this->get_disk_info_macos($path);
			default: return (object)['model' => null, 'serial' => null];
		}
	}

	/**
	 * Get disk model and serial number (Windows).
	 * @param string $path Volume path.
	 * @return object
	 */
	private function get_disk_info_windows(string $path) : object {
		$real_path = \realpath($path);
		if($real_path === false) return (object)['model' => null, 'serial' => null];
		$letter = \strtoupper(\substr($real_path, 0, 2));
		$cmd = "wmic path Win32_LogicalDiskToPartition get Antecedent,Dependent";
		\exec($cmd, $output);
		$partition = null;
		foreach($output as $line){
			if(\str_contains($line, $letter)){
				if(\preg_match('/Disk #(\d+), Partition #(\d+)/', $line, $m)){
					$partition = ['disk' => $m[1], 'partition' => $m[2]];
					break;
				}
			}
		}
		if($partition === null) return (object)['model' => null, 'serial' => null];
		$cmd = "wmic diskdrive where \"Index={$partition['disk']}\" get Model,SerialNumber /value";
		\exec($cmd, $disk_output);
		$model = null;
		$serial = null;
		foreach($disk_output as $line){
			if(\str_starts_with($line, 'Model=')){
				$model = \trim(\explode('=', $line)[1]);
			}
			if(\str_starts_with($line, 'SerialNumber=')){
				$serial = \trim(\explode('=', $line)[1]);
				if(\preg_match('/^\S+/', $serial, $m)){
					$serial = $m[0];
				}
				$serial = \rtrim("$serial", ".");
			}
		}
		return (object)['model' => $model, 'serial' => $serial];
	}

	/**
	 * Get disk model and serial number (Linux).
	 * Works with SATA, NVMe, LVM and other device types.
	 *
	 * @param string $path Volume path.
	 * @return object
	 */
	private function get_disk_info_linux(string $path) : object {
		$real_path = \realpath($path);
		if(!$real_path) return (object)['model' => null, 'serial' => null];
		$device = null;
		\exec("findmnt -no SOURCE ".\escapeshellarg($real_path)." 2>/dev/null", $out);
		if(!empty($out[0])){
			$device = \trim($out[0]);
		}
		if(!$device){
			\exec("df ".\escapeshellarg($real_path)." | tail -1 | awk '{print $1}'", $out);
			$device = $out[0] ?? null;
		}

		if(!$device || !\file_exists($device)){
			return (object)['model' => null, 'serial' => null];
		}

		\exec("lsblk -no PKNAME ".\escapeshellarg($device)." 2>/dev/null", $parent_out);
		$parent = $parent_out[0] ?? null;

		if($parent){
			$base_device = "/dev/".\trim($parent);
		} else {
			$base_device = $device;
		}

		if(!\file_exists($base_device)){
			return (object)['model' => null, 'serial' => null];
		}

		$model = null;
		\exec("lsblk -d -no MODEL ".\escapeshellarg($base_device)." 2>/dev/null", $model_out);
		if(!empty($model_out[0])){
			$model = \trim($model_out[0]);
		}

		$serial = null;
		\exec("udevadm info --query=property --name=".\escapeshellarg($base_device)." 2>/dev/null", $udev_out);
		foreach ($udev_out as $line){
			if(\str_starts_with($line, 'ID_SERIAL=')){
				$serial = \trim(\explode('=', $line, 2)[1]);
				if($model){
					$serial = \str_replace(\str_replace(" ", "_", $model)."_", "", $serial);
				}
				break;
			}
		}
		return (object)['model' => $model, 'serial' => $serial];
	}

	/**
	 * Get disk model and serial number (MacOS).
	 * @param string $path Volume path.
	 * @return object
	 */
	private function get_disk_info_macos(string $path) : object {
		$real_path = \realpath($path);
		\exec("df ".\escapeshellarg($real_path)." | tail -1 | awk '{print $1}'", $output);
		$device = $output[0] ?? null;
		if(!$device) return (object)['model' => null, 'serial' => null];
		\preg_match('/disk\d+/', $device, $matches);
		$disk = $matches[0] ?? null;
		if(!$disk) return (object)['model' => null, 'serial' => null];
		\exec("diskutil info $disk", $disk_info);
		$model = null;
		$serial = null;
		foreach($disk_info as $line){
			if(\str_contains($line, 'Device / Media Name:')){
				$model = \trim(\explode(':', $line)[1]);
			}
			if(\str_contains($line, 'Disk / Partition UUID:')){
				$serial = \trim(\explode(':', $line)[1]);
			}
		}
		return (object)['model' => $model, 'serial' => $serial];
	}

	/**
	 * Inserts or updates a media item's metadata in the database.
	 * @param string $relative_path The relative path of the media item.
	 * @param array $values An associative array of values to set (e.g., 'checksum', 'size', 'modification_date', 'validation_date').
	 * @param ?int $previous_file_size Previous file size.
	 * @return bool True if the operation was successful, false if the database is not connected.
	 */
	private function set_in_db(bool $update, string $relative_path, array $values, ?int $previous_file_size = null) : bool {
		if(\is_null($this->db)) return false;

		$columns = [];
		$placeholders = [];
		$params = [];

		if(isset($values['checksum'])){
			$columns[] = "`checksum`";
			$placeholders[] = ":checksum";
			$params[':checksum'] = $values['checksum'];
		}
		if(isset($values['mime_type'])){
			$columns[] = "`mime_type`";
			$placeholders[] = ":mime_type";
			$params[':mime_type'] = $values['mime_type'];
		}
		if(isset($values['size'])){
			if(!\is_null($previous_file_size)){
				$this->set_volume_size($this->get_volume_size() - $previous_file_size);
			}
			$this->set_volume_size($this->get_volume_size() + $values['size']);
			$columns[] = "`size`";
			$placeholders[] = ":size";
			$params[':size'] = $values['size'];
		}
		if(isset($values['modification_date'])){
			$columns[] = "`modification_date`";
			$placeholders[] = ":modification_date";
			$params[':modification_date'] = $values['modification_date'];
		}
		if(isset($values['validation_date'])){
			$columns[] = "`validation_date`";
			$placeholders[] = ":validation_date";
			$params[':validation_date'] = $values['validation_date'];
		}

		if($update){
			$query = $this->db->prepare("SELECT * FROM `$this->table_data` WHERE `path` = :path");
			$query->bindParam(':path', $relative_path);
			$query->execute();
			$item = $query->fetch(PDO::FETCH_OBJ);
		}

		if(isset($item->id)){
			$update_parts = [];
			foreach($params as $key => $value){
				$column = \trim($key, ':');
				$update_parts[] = "`$column` = $key";
			}
			$update_claus = \implode(", ", $update_parts);
			$stmt = $this->db->prepare("UPDATE `$this->table_data` SET $update_claus WHERE `id` = :id");
			$params[':id'] = $item->id;
		} else {
			$columns[] = "`path`";
			$placeholders[] = ":path";
			$params[':path'] = $relative_path;
			$columns_clause = \implode(", ", $columns);
			$placeholders_clause = \implode(", ", $placeholders);
			$stmt = $this->db->prepare("INSERT INTO `$this->table_data` ($columns_clause) VALUES ($placeholders_clause)");
		}

		foreach($params as $key => $value){
			$stmt->bindValue($key, $value);
		}

		$stmt->execute();

		return true;
	}

	/**
	 * Gets real volume size from database in bytes.
	 * @return int Volume size in bytes.
	 */
	private function count_volume_size() : int {
		if(\is_null($this->db)) return 0;
		$result = $this->db->query("SELECT SUM(`size`) AS `size` FROM `$this->table_data`", PDO::FETCH_OBJ);
		return $result->fetch()->size ?? 0;
	}

	/**
	 * Allocates space for the database file to a specified size.
	 * If the current file size is less than the allocation, it expands the file.
	 */
	private function allocate() : void {
		$current_size = \filesize($this->database);
		if($current_size < $this->get_minimum_db_size()){
			$empty_space = $this->get_minimum_db_size() - $current_size;
			$file = \fopen($this->database, 'r+');
			\fseek($file, $empty_space - 1, SEEK_END);
			\fwrite($file, "\0");
			\fclose($file);
		}
	}

	/**
	 * Retrieves the current version of a given database table.
	 *
	 * Optionally performs a migration check before retrieving the version.
	 * @param string $table The name of the table to get the version for.
	 * @param bool $migrate If true, `migrate()` will be called before checking the version. Defaults to true.
	 * @return int The version number of the table, or 0 if not found.
	 */
	private function get_version(string $table, bool $migrate = true) : int {
		if(\is_null($this->db)) return -1;
		if($migrate) $this->migrate();
		if(!$this->table_exists($table)) return 0;
		$stmt = $this->db->prepare("SELECT `version` FROM `$this->table_version` WHERE `table_name` = :table");
		$stmt->bindValue(':table', $table, PDO::PARAM_STR);
		$stmt->execute();
		$row = $stmt->fetch(PDO::FETCH_OBJ);
		return $row ? \intval($row->version) : 0;
	}

	/**
	 * Sets or updates the version of a given database table.
	 * @param string $table The name of the table whose version is to be set.
	 * @param int $version The new version number.
	 * @return bool True if operation was successful, false otherwise.
	 */
	private function set_version(string $table, int $version) : bool {
		if(\is_null($this->db)) return false;
		if($version == 1){
			$insert = $this->db->prepare("INSERT INTO `$this->table_version` (`table_name`, `version`) VALUES (:table, :version)");
			$insert->execute([
				':table' => $table,
				':version' => $version,
			]);
		} else {
			$update = $this->db->prepare("UPDATE `$this->table_version` SET `version` = :version WHERE `table_name` = :table");
			$update->execute([
				':version' => $version,
				':table' => $table,
			]);
		}
		return true;
	}

	/**
	 * Retrieves a configuration value by its name.
	 * @param string $name The name of the configuration setting.
	 * @param string|null $default The default value to return if the configuration name is not found. Defaults to null.
	 * @return string|null The retrieved configuration value, or the default value if not found.
	 */
	private function get_value(string $name, ?string $default = null) : ?string {
		if(\is_null($this->db)) return null;
		$stmt = $this->db->prepare("SELECT `value` FROM `$this->table_config` WHERE `name` = :name LIMIT 1");
		$stmt->bindValue(':name', $name, PDO::PARAM_STR);
		$stmt->execute();
		$row = $stmt->fetch(PDO::FETCH_OBJ);
		return $row ? $row->value : $default;
	}

	/**
	 * Retrieves all configuration values as an associative array (name => value).
	 * @return array<string, string> The configuration values.
	 */
	private function get_values() : array {
		if(\is_null($this->db)) return [];
		$stmt = $this->db->prepare("SELECT `name`, `value` FROM `$this->table_config`");
		$stmt->execute();
		$result = [];
		while($row = $stmt->fetch(PDO::FETCH_OBJ)){
			$result[$row->name] = $row->value;
		}
		return $result;
	}

	/**
	 * Sets or updates a configuration value.
	 *
	 * If the configuration name does not exist, it will be inserted. Otherwise, it will be updated.
	 * @param string $name The name of the configuration setting.
	 * @param string $value The value to set for the configuration setting.
	 * @return bool True if operation was successful, false otherwise.
	 */
	private function set_value(string $name, string $value) : bool {
		if(\is_null($this->db)) return false;
		if(\is_null($this->get_value($name))){
			$insert = $this->db->prepare("INSERT INTO `$this->table_config` (`name`, `value`) VALUES (:name, :value)");
			$insert->execute([
				':name' => $name,
				':value' => $value,
			]);
		} else {
			$update = $this->db->prepare("UPDATE `$this->table_config` SET `value` = :value WHERE `name` = :name");
			$update->execute([
				':name' => $name,
				':value' => $value,
			]);
		}
		return true;
	}
	
	/**
	 * Sets volume usage size in bytes
	 * @return ?int Volume size in bytes
	 */
	private function set_volume_size(?int $value) : void {
		$this->volume_size = $value;
	}

	/**
	 * Sets the volume ID.
	 * @param string $value The volume ID to set.
	 * @return void
	 */
	private function set_volume_id(string $value) : void {
		$this->volume_id = $value;
		$this->set_value('VOLUME_ID', $value);
	}

}

?>