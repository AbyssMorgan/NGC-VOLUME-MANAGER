<?php

/**
 * NGC-VOLUME-MANAGER v2.8.2 - Component
 *
 * © 2026 Abyss Morgan
 *
 * This component is free to use in both non-commercial and commercial projects.
 * No attribution required, but appreciated.
 */

declare(strict_types=1);

namespace App\Services;

use Exception;
use Throwable;
use App\VolumeManager;
use NGC\Core\IniFile;
use NGC\Core\Request;
use App\Services\VolumeIntegrity as VI;
use App\Services\VolumeDictionary as VD;

/**
 * Class VolumeService
 * Provides services for managing volumes.
 */
final class VolumeService {

	/**
	 * The core VolumeManager instance.
	 * @var VolumeManager
	 */
	private VolumeManager $core;

	/**
	 * Path to volume information INI file.
	 * @var string
	 */
	public string $path_volume_info = '.Volume/VolumeInfo.ini';

	/**
	 * Path to volume integrity database file.
	 * @var string
	 */
	public string $path_volume_db = '.Volume/VolumeIntegrity.db';

	/**
	 * Path to volume lock file. 
	 * @var string
	 */
	public string $path_volume_lock = '.Volume/ngc-vm.lock';

	/**
	 * Folder for processing operations.
	 * @var string
	 */
	public string $folder_process;

	/**
	 * Folder for aborted operations.
	 * @var string
	 */
	public string $folder_abort;

	/**
	 * File for processing status.
	 * @var string
	 */
	public string $file_process;

	/**
	 * File for abort status.
	 * @var string
	 */
	public string $file_abort;

	/**
	 * HTTP request service instance.
	 * @var Request
	 */
	public Request $request;

	/**
	 * Cache volume path.
	 * @var IniFile
	 */
	public IniFile $cache_volume_path;

	/**
	 * Cache volume name.
	 * @var IniFile
	 */
	public IniFile $cache_volume_name;

	/**
	 * Callback URL for cURL operations.
	 * @var ?string
	 */
	private ?string $curl_callback = null;

	/**
	 * Tool id for cURL requests.
	 * @var ?int
	 */
	private ?int $curl_tool_id = null;

	/**
	 * Tool name for cURL requests.
	 * @var ?string
	 */
	private ?string $curl_tool_name = null;

	/**
	 * Volume ID for cURL requests.
	 * @var ?string
	 */
	private ?string $curl_volume_id = null;

	/**
	 * Volume name for cURL requests.
	 * @var ?string
	 */
	private ?string $curl_volume_name = null;

	/**
	 * Backup name for cURL requests.
	 * @var ?string
	 */
	private ?string $curl_backup_name = null;

	/**
	 * Internal mapping of volume data.
	 * @var array
	 */
	private array $volume_internal_map = [];

	/**
	 * Internal volume identifier counter.
	 * @var int
	 */
	private int $volume_internal_id = 0;
	
	/**
	 * An array of folders to search for volumes.
	 * @var array
	 */
	private array $search_folders;

	/**
	 * File meta internal id.
	 * @var int
	 */
	public const int FM_INTERNAL_ID = 0;

	/**
	 * File meta has file.
	 * @var int
	 */
	public const int FM_HAS_FILE = 1;

	/**
	 * File meta path.
	 * @var int
	 */
	public const int FM_PATH = 2;

	/**
	 * File meta file size.
	 * @var int
	 */
	public const int FM_SIZE = 3;

	/**
	 * File meta modification date.
	 * @var int
	 */
	public const int FM_MODIFICATION_DATE = 4;

	/**
	 * File meta mime type.
	 * @var int
	 */
	public const int FM_MIME_TYPE = 5;

	/**
	 * File meta checksum.
	 * @var int
	 */
	public const int FM_CHECKSUM = 6;

	/**
	 * File meta validation date.
	 * @var int
	 */
	public const int FM_VALIDATION_DATE = 7;

	/**
	 * File meta writable.
	 * @var int
	 */
	public const int FM_WRITABLE = 8;

	/**
	 * Constructor.
	 * @param VolumeManager $core The core VolumeManager instance.
	 */
	public function __construct(VolumeManager $core){
		$pid = \getmypid();
		$os_name = \php_uname();
		$this->core = $core;
		$this->folder_process = $this->core->get_path("{$this->core->app_data}/process");
		$this->folder_abort = $this->core->get_path("{$this->core->app_data}/abort");
		$this->file_process = $this->core->get_path("{$this->folder_process}/$pid.operation");
		$this->file_abort = $this->core->get_path("{$this->folder_abort}/$pid");
		$this->request = new Request(false, [], [], $this->core->config->get('HTTP_VERSION'));
		$this->request->set_option(CURLOPT_USERAGENT, "{$this->core->app_code}/{$this->core->version} ($os_name)");
		$this->cache_volume_path = new IniFile($this->core->get_path("{$this->core->app_data}/cache_volume_path.ini"), true);
		$this->cache_volume_name = new IniFile($this->core->get_path("{$this->core->app_data}/cache_volume_name.ini"), true);
		if(isset($search_folders)){
			$this->search_folders = $search_folders;
		} else {
			$search_folders = $core->config->get('VOLUME_INFO_SEARCH_FOLDERS');
			if(!\is_null($search_folders)){
				$this->search_folders = \explode(";", $search_folders);
			} else {
				$this->search_folders = [];
			}
		}
		if(!\file_exists($this->folder_process)){
			$this->core->mkdir($this->folder_process, false);
		}
		if(!\file_exists($this->folder_abort)){
			$this->core->mkdir($this->folder_abort, false);
		}
		$this->core->delete($this->file_process, false);
		$this->core->delete($this->file_abort, false);
		$this->core->delete($this->core->get_path("{$this->core->app_data}/path_cache.ini"), false);
	}

	/**
	 * Allocates space on a disk for a file.
	 * @param array $disks The array of disks.
	 * @param int $file_size The file size to allocate.
	 * @param array $integrity_db Integrity informations.
	 * @param string|null $source_volume_id The source volume ID to exclude.
	 * @return object|null The allocation object or null.
	 */
	public function allocate(array $disks, int $file_size, array &$integrity_db, ?string $source_volume_id = null) : ?object {
		foreach($disks as $disk){
			if(\is_null($disk->path)) continue;
			if($source_volume_id === $disk->volume_id) continue;
			if(isset($integrity_db[$disk->internal_id])){
				$reservation_size = $integrity_db[$disk->internal_id]->get_reservation_size();
				$max_allocation = $integrity_db[$disk->internal_id]->get_max_allocation_size();
			} else {
				$reservation_size = 0;
				$max_allocation = 0;
			}
			$disk_free_space = \disk_free_space($disk->path) - $reservation_size;
			if($disk_free_space < $file_size) continue;
			if(isset($integrity_db[$disk->internal_id]) && !\is_null($max_allocation) && $max_allocation > 0){
				$disk_total_space = \min($max_allocation, \disk_total_space($disk->path));
				$disk_total_usage = $integrity_db[$disk->internal_id]->get_volume_size();
				$disk_free_space = $disk_total_space - $disk_total_usage - $reservation_size;
				if($disk_free_space < $file_size) continue;
			}
			return (object)[
				'path' => $disk->path,
				'volume_id' => $disk->volume_id,
			];
		}
		return null;
	}

	/**
	 * Gets the volume info path.
	 * @return string The volume info path.
	 */
	public function get_volume_info_path() : string {
		$path_volume_info = $this->core->config->get('PATH_VOLUME_INFO');
		if(\is_null($path_volume_info)) return $this->core->path_volume_info;
		return $this->core->get_path($this->core->get_variable($path_volume_info));
	}

	/**
	 * Gets the filters for a disk.
	 * @param string $disk The disk path.
	 * @param string $type The filter type.
	 * @return array The filters array.
	 */
	public function get_filters(string $disk, string $type) : array {
		$list = $this->core->get_path("$disk/.Volume/$type.lst");
		if(!\file_exists($list)) return [];
		return \file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	}

	/**
	 * Gets the folders for a disk.
	 * @param string $disk The disk path.
	 * @return array|false The folders array or false.
	 */
	public function get_folders(string $disk) : array|false {
		$list = $this->core->get_path("$disk/.Volume/folders.lst");
		if(!\file_exists($list)){
			$this->core->echo("File \"$list\" not found");
			return false;
		}
		$folders = \file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		foreach($folders as $k => $v){
			$folders[$k] = $this->core->get_path("$disk/$v");
			$this->core->echo("Process \"{$folders[$k]}\"");
			if(!$this->core->is_valid_path($folders[$k]) || \is_file($folders[$k])){
				$this->core->echo("Folder \"{$folders[$k]}\" is not a valid path, check \"$list\"");
				return false;
			} elseif(\strtolower($v) == '.volume'){
				$this->core->echo("Can't use \".Volume\" as folder, check \"$list\"");
				return false;
			}
		}
		return $folders;
	}

	/**
	 * Logs an error message.
	 * @param string $message The error message.
	 * @param bool $pause Whether to pause after logging.
	 * @return void
	 */
	public function log_error(string $message, bool $pause = false) : void {
		if($this->core->json){
			$pause = false;
			$this->core->json(['error' => true, 'message' => $message]);
		} else {
			$this->core->echo($message);
		}
		$this->core->write_error($message);
		$this->send_log("Error", $message);
		if($pause){
			$this->core->pause("Operation aborted, press any key to back");
		}
	}

	/**
	 * Generates a volume ID.
	 * @param string $name The volume name.
	 * @param string $register_date The register date.
	 * @return string The volume ID.
	 */
	public function generate_volume_id(string $name, string $register_date) : string {
		$hash = \strtoupper(\hash(VD::HASH_ALGORITHM_VOLUME_ID, "{$register_date}{$name}"));
		return \implode('-', \str_split($hash, 4));
	}

	/**
	 * Gets the volume config.
	 * @param string $disk The volume path.
	 * @return IniFile|false The config or false.
	 */
	public function get_volume_config(string $disk) : IniFile|false {
		$volume_config_file = $this->core->get_path("$disk/{$this->path_volume_info}");
		$volume_config = new IniFile($volume_config_file, true);
		if($this->validate_volume_config($disk, $volume_config)){
			return $volume_config;
		}
		return false;
	}

	/**
	 * Gets backup config data types.
	 * @return array Backup config data types.
	 */
	public function get_config_backup_types() : array {
		return [
			'NGC_VM_BACKUP_NAME' => 'string',
			'NGC_VM_CLEAR_EMPTY_FOLDERS' => 'boolean',
			'NGC_VM_CLEAR_UNKNOWN_FILES' => 'boolean',
			'NGC_VM_CURL_CALLBACK' => '?string',
			'NGC_VM_DESTINATION' => 'string',
			'NGC_VM_HIDE_IN_SELECTION' => 'boolean',
			'NGC_VM_MAX_ALLOCATION_SIZE' => 'integer',
			'NGC_VM_MIRROR_MODE' => 'boolean',
			'NGC_VM_PAUSE_BEFORE_COPY_NEW_ELEMENTS' => 'boolean',
			'NGC_VM_SOURCE' => 'string',
		];
	}

	/**
	 * Gets backup config default values.
	 * @return array Backup config default values.
	 */
	public function get_config_backup_defaults() : array {
		return [
			'NGC_VM_CLEAR_EMPTY_FOLDERS' => true,
			'NGC_VM_CLEAR_UNKNOWN_FILES' => true,
			'NGC_VM_CURL_CALLBACK' => null,
			'NGC_VM_HIDE_IN_SELECTION' => false,
			'NGC_VM_MAX_ALLOCATION_SIZE' => 0,
			'NGC_VM_MIRROR_MODE' => true,
			'NGC_VM_PAUSE_BEFORE_COPY_NEW_ELEMENTS' => false,
		];
	}

	/**
	 * Gets volume config data types.
	 * @return array Volume config data types.
	 */
	public function get_config_volume_types() : array {
		return [
			'NGC_VM_CURL_CALLBACK' => '?string',
			'group_name' => 'string',
			'name' => 'string',
			'volume_id' => 'string',
		];
	}

	/**
	 * Gets volume config default values.
	 * @return array Volume config default values.
	 */
	public function get_config_volume_defaults() : array {
		return [
			'NGC_VM_CURL_CALLBACK' => null,
		];
	}

	/**
	 * Validates backup config.
	 * @param string $backup_config_file The config file path.
	 * @param IniFile $backup_config Backup instance config.
	 * @param bool $silent Determine if print errors.
	 * @return bool True if valid, false otherwise.
	 */
	public function validate_backup_config(string $backup_config_file, IniFile $backup_config, bool $silent = false) : bool {
		$backup_config->toggle_sort(true);
		$migrations = [
			'LABEL' => 'NGC_VM_BACKUP_NAME',
			'INTERACTIVE_HIDE' => 'NGC_VM_HIDE_IN_SELECTION',
			'MIRROR_MODE' => 'NGC_VM_MIRROR_MODE',
			'CLEAR_UNKNOWN_FILES' => 'NGC_VM_CLEAR_UNKNOWN_FILES',
			'CLEAR_EMPTY_FOLDERS' => 'NGC_VM_CLEAR_EMPTY_FOLDERS',
			'PAUSE_BEFORE_COPY_NEW_ELEMENTS' => 'NGC_VM_PAUSE_BEFORE_COPY_NEW_ELEMENTS',
		];
		foreach($migrations as $old => $new){
			if($backup_config->is_set($old)){
				$backup_config->rename($old, $new);
			}
		}
		if($backup_config->is_set('SOURCE')){
			$sources = [];
			$items = \explode(";", \strval($backup_config->get('SOURCE', '')));
			foreach($items as $item){
				$volume_id = $backup_config->get("SOURCE_{$item}");
				if(\is_null($volume_id)) continue;
				$backup_config->unset("SOURCE_{$item}");
				$sources[] = $volume_id;
			}
			$backup_config->set('NGC_VM_SOURCE', \implode(";", $sources));
			$backup_config->unset("SOURCE");
		}
		if($backup_config->is_set('DESTINATION')){
			$destinations = [];
			$items = \explode(";", \strval($backup_config->get('DESTINATION', '')));
			foreach($items as $item){
				$volume_id = $backup_config->get("DESTINATION_{$item}");
				if(\is_null($volume_id)) continue;
				$backup_config->unset("DESTINATION_{$item}");
				$destinations[] = $volume_id;
			}
			$backup_config->set('NGC_VM_DESTINATION', \implode(";", $destinations));
			$backup_config->unset("DESTINATION");
		}

		$types = $this->get_config_backup_types();
		$defaults = $this->get_config_backup_defaults();

		$required = [
			'NGC_VM_BACKUP_NAME',
			'NGC_VM_SOURCE',
			'NGC_VM_DESTINATION',
		];

		$errors = [];

		foreach($defaults as $k => $v){
			if(\is_null($backup_config->get($k))){
				$backup_config->set($k, $v);
			}
		}
		foreach($required as $k){
			if(\is_null($backup_config->get($k))){
				$errors[] = "Missing \"$k\" config";
			}
		}
		foreach($types as $k => $type){
			$nullable = \str_starts_with($type, "?");
			$type = \str_replace("?", "", $type);
			$value = $backup_config->get($k);
			if(\gettype($value) == $type) continue;
			if($nullable && \is_null($value)) continue;
			$errors[] = "Value \"$k\" must be type $type";
		}

		if(!empty($errors)){
			if(!$silent){
				$this->core->write_error("Invalid config in: \"$backup_config_file\"");
				$this->core->write_error($errors);
				$this->core->echo("Invalid config in: \"$backup_config_file\"");
				$this->core->print_help($errors);
			}
			return false;
		}

		if($backup_config->is_changed()){
			$backup_config->save();
		}
		return true;
	}

	/**
	 * Validates volume config.
	 * @param string $disk Volume path.
	 * @param IniFile $volume_config Volume config.
	 * @return bool True if valid, false otherwise.
	 */
	public function validate_volume_config(string $disk, IniFile $volume_config) : bool {
		$volume_config_file = $this->core->get_path("$disk/{$this->path_volume_info}");
		$volume_config->toggle_sort(true);

		$types = $this->get_config_volume_types();
		$defaults = $this->get_config_volume_defaults();
		
		$required = [
			'group_name',
			'name',
			'volume_id',
		];

		$errors = [];
		
		foreach($defaults as $k => $v){
			if(\is_null($volume_config->get($k))){
				$volume_config->set($k, $v);
			}
		}
		foreach($required as $k){
			if(\is_null($volume_config->get($k))){
				$errors[] = "Missing \"$k\" config";
			}
		}
		foreach($types as $k => $type){
			$nullable = \str_starts_with($type, "?");
			$type = \str_replace("?", "", $type);
			$value = $volume_config->get($k);
			if(\gettype($value) == $type) continue;
			if($nullable && \is_null($value)) continue;
			$errors[] = "Value \"$k\" must be type $type";
		}

		if(!empty($errors)){
			$this->core->write_error("Invalid config in: \"$volume_config_file\"");
			$this->core->write_error($errors);
			$this->core->echo("Invalid config in: \"$volume_config_file\"");
			$this->core->print_help($errors);
			return false;
		}

		if($volume_config->is_changed()){
			$volume_config->save();
		}
		return true;
	}

	/**
	 * Selects a volume.
	 * @param string $label The label.
	 * @param bool $require_db Whether to require database.
	 * @param bool $require_folders Whether to require folders config.
	 * @param array|string $except The volumes to except.
	 * @return string|false The selected volume or false.
	 */
	public function select_volume(string $label, bool $require_db, bool $require_folders, array|string $except = []) : string|false {
		if(\gettype($except) == 'string'){
			$except = [$except];
		}
		$data_table = [];
		$options = [];
		$id = 0;

		foreach($this->get_volumes() as $volume){
			if(!\file_exists($this->core->get_path("$volume->path/{$this->path_volume_info}"))) continue;
			if($require_db && !\file_exists($this->core->get_path("$volume->path/{$this->path_volume_db}"))) continue;
			if($require_folders && !\file_exists($this->core->get_path("$volume->path/.Volume/folders.lst"))) continue;
			if(\in_array($volume->path, $except)) continue;
			$data_table[] = [$id, "- $volume->group_name > $volume->name", "[{$volume->path}]"];
			$options[$id] = $volume->path;
			$id++;
		}
		unset($volume, $volume_info);

		$this->core->echo("Volumes:");
		$this->core->print_data_table($this->core->get_data_table($data_table));
		$this->core->echo();

		while(true){
			$action = $this->core->get_input($label);
			if($action == '#') return false;
			if(!isset($options[$action])) continue;
			$this->core->clear(true);
			break;
		}

		return $options[$action];
	}

	/**
	 * Select backup instance.
	 * @param string $label The label.
	 * @param bool $with_hidden With hidden.
	 * @return IniFile|false The backup instance or false.
	 */
	public function select_backup(string $label, bool $with_hidden) : IniFile|false {
		$data_table = [];
		$id = 0;
		
		$files = $this->core->get_files($this->core->path_config_backup, ['ini']);
		foreach($files as $file){
			$ini = new IniFile($file);
			if(!$this->core->manager->validate_backup_config($file, $ini, true)) continue;
			if($ini->get('NGC_VM_HIDE_IN_SELECTION') && !$with_hidden) continue;
			$data_table[] = [$id, "- ".$ini->get('NGC_VM_BACKUP_NAME')];
			$options[$id] = $ini;
			$id++;
		}
		unset($files, $file);

		$this->core->echo("Profiles:");
		$this->core->print_data_table($this->core->get_data_table($data_table));
		$this->core->echo();
		
		while(true){
			$action = $this->core->get_input($label);
			if($action == '#') return false;
			if(!isset($options[$action])) continue;
			$this->core->clear(true);
			break;
		}

		return $options[$action];
	}

	/**
	 * Selects a cached volume.
	 * @param string $label The label.
	 * @param string|null $except The volume to except.
	 * @return string|false The selected volume or false.
	 */
	public function select_cached_volume(string $label, ?string $except = null) : string|false {
		$data_table = [];
		$options = [];
		$volumes = [];

		$volume_info_path = $this->get_volume_info_path();

		$databases = $this->core->get_files($volume_info_path, ['db']);
		foreach($databases as $database){
			$volume_id = \pathinfo($database, PATHINFO_FILENAME);
			if($except === $volume_id) continue;
			$integrity = new VolumeIntegrity($database, '', $this->core->get_system_type());
			$volumes[] = [
				'group_name' => $integrity->get_volume_group(),
				'name' => $integrity->get_volume_name(),
				'database' => $database,
				'date' => \date("Y-m-d", \filemtime($database)),
			];
			$integrity->disconnect();
			unset($integrity);
		}
		unset($databases, $database);

		\usort($volumes, function(array $a, array $b) : int {
			$group_compare = \strcmp($a['group_name'], $b['group_name']);
			if($group_compare !== 0) return $group_compare;
			return \strcmp($a['name'], $b['name']);
		});

		foreach($volumes as $id => $volume){
			$data_table[] = [$id, "- {$volume['group_name']} > {$volume['name']}", "[{$volume['date']}]"];
			$options[$id] = $volume['database'];
		}

		$this->core->echo("Volumes:");
		$this->core->print_data_table($this->core->get_data_table($data_table));
		$this->core->echo();

		while(true){
			$action = $this->core->get_input($label);
			if($action == '#') return false;
			if(!isset($options[$action])) continue;
			$this->core->clear(true);
			break;
		}
		
		return $options[$action];
	}

	/**
	 * Updates cached volumes.
	 * @return bool True if successful, false otherwise.
	 */
	public function update_cached_volumes() : bool {
		$volume_info_path = $this->get_volume_info_path();
		if(!\file_exists($volume_info_path)){
			$this->core->manager->log_error("Folder \"$volume_info_path\" not exists", $this->core->interactive);
			return false;
		}
		if(!$this->core->json) $this->core->echo("Update integrity cache");
		foreach($this->get_volumes() as $volume_id => $volume_data){
			$lock_write_path = $this->core->get_path("$volume_data->path/{$this->core->manager->path_volume_lock}");
			$lock_write_handler = @\fopen($lock_write_path, 'c');
			if(!$lock_write_handler){
				$this->core->manager->log_error("Failed open file \"$lock_write_path\"");
				continue;
			}
			if(!\flock($lock_write_handler, LOCK_EX | LOCK_NB)){
				$database = $this->core->get_path("$volume_data->path/{$this->core->manager->path_volume_db}");
				$this->core->manager->log_error("Another process is already running on \"$database\"");
				@\fclose($lock_write_handler);
				continue;
			}
			$db_real = $this->core->get_path("$volume_data->path/{$this->path_volume_db}");
			if(!\file_exists($db_real)) continue;
			$db_cache = $this->core->get_path("$volume_info_path/$volume_id.db");
			$db_lock = $this->core->get_path("$volume_info_path/$volume_id.lock");
			if(\file_exists($db_lock)) continue;
			if(\file_exists($db_real)){
				$hash_real = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_real);
			} else {
				$hash_real = '#1';
			}
			if(\file_exists($db_cache)){
				$hash_cache = \hash_file(VD::HASH_ALGORITHM_COMPARE_DB, $db_cache);
			} else {
				$hash_cache = '#2';
			}
			if($hash_real != $hash_cache){
				if(!$this->core->json) $this->core->echo("Copy \"$db_real\" to \"$db_cache\"");
				if(!$this->core->acopy_ssd($db_real, $db_cache)){
					$this->log_error("Failed copy \"$db_real\" to \"$db_cache\"");
				}
			}
			if(\is_resource($lock_write_handler)){
				@\fclose($lock_write_handler);
			}
			if(isset($lock_write_path)){
				$this->core->delete($lock_write_path);
			}
			unset($hash_real, $hash_cache);
		}
		if(!$this->core->json) $this->core->echo();
		return true;
	}

	/**
	 * Sets cURL callback for volume.
	 * @param string|null $curl_callback The callback.
	 * @param int $tool_id The tool name.
	 * @param string $tool_name The tool name.
	 * @param string $volume_id The volume ID.
	 * @param string $volume_name The volume name.
	 * @return void
	 */
	public function set_curl_callback_volume(?string $curl_callback, int $tool_id, string $tool_name, string $volume_id, string $volume_name) : void {
		$this->reset_curl_callback();
		$this->curl_callback = $curl_callback;
		$this->curl_tool_id = $tool_id;
		$this->curl_tool_name = $tool_name;
		$this->curl_volume_id = $volume_id;
		$this->curl_volume_name = $volume_name;
	}

	/**
	 * Sets cURL callback for backup.
	 * @param string|null $curl_callback The callback.
	 * @param int $tool_id The tool name.
	 * @param string $tool_name The tool name.
	 * @param string $backup_name The backup name.
	 * @return void
	 */
	public function set_curl_callback_backup(?string $curl_callback, int $tool_id, string $tool_name, string $backup_name) : void {
		$this->reset_curl_callback();
		$this->curl_callback = $curl_callback;
		$this->curl_tool_id = $tool_id;
		$this->curl_tool_name = $tool_name;
		$this->curl_backup_name = $backup_name;
	}

	/**
	 * Reset cURL callback for any type.
	 * @return void
	 */
	public function reset_curl_callback() : void {
		$this->curl_callback = null;
		$this->curl_tool_id = null;
		$this->curl_tool_name = null;
		$this->curl_volume_id = null;
		$this->curl_volume_name = null;
		$this->curl_backup_name = null;
	}

	/**
	 * Sends a log.
	 * @param string $log_type The log type.
	 * @param string $message The message.
	 * @return bool True if successful, false otherwise.
	 */
	public function send_log(string $log_type, string $message) : bool {
		if(\is_null($this->curl_callback) || $this->curl_callback == '') return false;
		$data = [
			'tool_id' => $this->curl_tool_id,
			'tool_name' => $this->curl_tool_name,
			'volume_id' => $this->curl_volume_id,
			'volume_name' => $this->curl_volume_name,
			'backup_name' => $this->curl_backup_name,
			'log_type' => $log_type,
			'message' => $message,
		];
		$this->core->write_log("POST $this->curl_callback ".\print_r($data, true));
		$response = $this->request->post($this->curl_callback, $data, true);
		if($response['code'] == 200) return true;
		$this->core->write_error(\print_r($response, true));
		return false;
	}

	/**
	 * Gets the volume internal ID.
	 * @param string $volume_id The volume ID.
	 * @return int The internal ID.
	 */
	public function get_volume_internal_id(string $volume_id) : int {
		if(!isset($this->volume_internal_map[$volume_id])){
			$this->volume_internal_map[$volume_id] = $this->volume_internal_id++;
		}
		return $this->volume_internal_map[$volume_id];
	}

	/**
	 * Gets the volume ID.
	 * @param int $internal_id The internal ID.
	 * @return string|null The volume ID or null.
	 */
	public function get_volume_id(int $internal_id) : ?string {
		$volume_id = \array_search($internal_id, $this->volume_internal_map);
		if($volume_id === false) return null;
		return $volume_id;
	}

	/**
	 * Cleans memory.
	 * @return void
	 */
	public function memory_clean() : void {
		\gc_collect_cycles();
		\gc_mem_caches();
	}

	/**
	 * Exception handler callback.
	 * @param Throwable $e exception data
	 * @return void
	 */
	public function exception_handler(Throwable $e) : void {
		try {
			$this->send_log("Error", "File:\x20\x20".$e->getFile());
			$this->send_log("Error", "Line:\x20\x20".$e->getLine());
			$this->send_log("Error", "Error:\x20".$e->getMessage());
			$this->send_log("Error", "Trace:\x20");
			$this->send_log("Error", \preg_replace('/^/m', "\x20", $e->getTraceAsString()));
		}
		catch(Exception $e){
			$this->core->echo("Failed report exception in exception_handler");
		}
	}

	/**
	 * Editor for folders.lst
	 * @param string $disk disk path
	 * @return void
	 */
	public function folders_editor(string $disk) : void {
		$selected_folders = [];
		$list = $this->core->get_path("$disk/.Volume/folders.lst");
		if(\file_exists($list)){
			$folders = \file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
			foreach($folders as $k => $v){
				$selected_folders[$v] = $this->core->get_path("$disk/$v");
			}
			unset($folders, $v, $k);
		}
		$available_folders = \array_merge($this->core->get_folders($disk, false, false), \array_keys($selected_folders));
		while(true){
			$options = [];
			$data_table = [];
			$id = 0;
			
			foreach($available_folders as $available_folder){
				$v = \pathinfo($available_folder, PATHINFO_BASENAME);
				if(\strtolower($v) == '.volume') continue;
				$path = $this->core->get_path("$disk/$v");
				$data_table[] = [$id, "- $v", isset($selected_folders[$v]) ? '[ON LIST]' : '[NOT USED]', !$this->core->is_valid_path($path) || \is_file($path) ? '[INVALID FOLDER]' : ''];
				$options[$id] = $v;
				$id++;
			}
			unset($v, $available_folder, $path);

			$this->core->clear(true);
			$this->core->echo("Edit file: \"$list\"");
			$this->core->echo("Enter $ to save and back to the menu");
			$this->core->echo("Enter # to discard and back to the menu");
			$this->core->echo();
			$this->core->echo("Folders:");
			$this->core->print_data_table($this->core->get_data_table($data_table));
			$this->core->echo();

			$index = $this->core->get_input("Folder: ");
			if($index == '$'){
				\file_put_contents($list, \implode("\n", \array_keys($selected_folders)));
				break;
			}
			if($index == '#'){
				break;
			}
			if(!isset($options[$index])) continue;

			$v = $options[$index];
			$path = $this->core->get_path("$disk/$v");
			if(isset($selected_folders[$v])){
				if($this->core->get_confirm("Folder \"$v\" is listed, do you want to remove it (Y/N): ")){
					unset($selected_folders[$v]);
				}
			} elseif($this->core->is_valid_path($path) && !\is_file($path)){
				if($this->core->get_confirm("Folder \"$v\" is not listed, do you want to add it (Y/N): ")){
					$selected_folders[$v] = $path;
				}
			}
			unset($path, $v);
			continue;
		}
	}

	/**
	 * Set global config attribute.
	 * @param IniFile $config
	 * @param string $attribute_id
	 * @return void
	 */
	public function set_global_attribute(IniFile &$config, string $attribute_id) : bool {
		switch(\strtoupper($attribute_id)){
			case '#': {
				if($config->is_changed()) $config->save();
				return true;
			}
			case '01': {
				$value = $this->core->get_input_folder("Logs folder: ", true);
				if($value === false) return false;
				$config->set('LOG_FOLDER', $value);
				break;
			}
			case '02': {
				$value = $this->core->get_input_folder("Volume info folder: ", true);
				if($value === false) return false;
				$config->set('PATH_VOLUME_INFO', $value);
				break;
			}
			case '03': {
				while(true){
					$value = $this->core->get_input_bytes_size("Write buffer size (4 KiB - 8 MiB): ");
					if($value === false) return false;
					$min = 4 * 1024;
					$max = 8 * 1024 * 1024;
					if($value < $min || $value > $max){
						$this->core->echo("Value must be in range");
						continue;
					}
					$config->set('WRITE_BUFFER_SIZE', $value);
					break;
				}
				break;
			}
			case '04': {
				while(true){
					$this->core->echo();
					$this->core->echo("HTTP versions:");
					foreach(VD::$http_version as $type_id => $type_name){
						$this->core->echo("$type_id - $type_name");
					}
					$this->core->echo();
					$index = $this->core->get_input("HTTP version: ");
					if($index == '#') return false;
					if(!isset(VD::$http_version[$index])) continue;
					$config->set('HTTP_VERSION', $index);
					break;
				}
				break;
			}
			case '05': {
				$value = $this->core->get_input_integer("Logs clean after days (0 - disabled): ", 0);
				if($value === false) return false;
				$config->set('LOGS_CLEAN_AFTER_DAYS', $value);
				break;
			}
			case 'T1': {
				$config->set('LOG_EVENT', $this->core->get_confirm("Logs events (Y/N): "));
				break;
			}
			case 'T2': {
				$config->set('LOG_ERROR', $this->core->get_confirm("Logs errors (Y/N): "));
				break;
			}
			case 'T3': {
				$config->set('OPEN_LOG_EVENT', $this->core->get_confirm("Open events log (Y/N): "));
				break;
			}
			case 'T4': {
				$config->set('OPEN_LOG_ERROR', $this->core->get_confirm("Open errors log (Y/N): "));
				break;
			}
			case 'U1': {
				$value = $this->core->get_input_file("Open file binary: ", false);
				if($value === false) return false;
				if(!\file_exists($value)) $value = null;
				$config->set('OPEN_FILE_BINARY', $value);
				break;
			}
			case 'U2': {
				while(true){
					$this->core->echo();
					$this->core->print_help([
						'Actions:',
						'1 - Add folder',
						'2 - Delete folder',
						'# - Back to config editor',
					]);
					$action = $this->core->get_input("Action: ");
					$this->core->echo();
					if($action == '#'){
						break;
					} elseif($action == '1'){
						$value = $this->core->get_input_folder("Folder: ", true);
						if($value === false) break;
						$raw = $config->get('VOLUME_INFO_SEARCH_FOLDERS');
						if(!\is_null($raw)){
							$items = \explode(";", $raw);
						} else {
							$items = [];
						}
						$items[] = $value;
						if(!empty($items)){
							$config->set('VOLUME_INFO_SEARCH_FOLDERS', \implode(";", $items));
						} else {
							$config->set('VOLUME_INFO_SEARCH_FOLDERS', null);
						}
						break;
					} elseif($action == '2'){
						$data_table = [];
						$raw = $config->get('VOLUME_INFO_SEARCH_FOLDERS');
						$id = 0;

						if(!\is_null($raw)){
							$items = \explode(";", $raw);
						} else {
							$items = [];
						}
						foreach($items as $item){
							$data_table[] = [$id, "- $item"];
							$options[$id] = $item;
							$id++;
						}

						$this->core->echo("Folders:");
						$this->core->print_data_table($this->core->get_data_table($data_table));
						$this->core->echo();

						while(true){
							$action = $this->core->get_input("Folder: ");
							if($action == '#') break 1;
							if(!isset($options[$action])) continue 1;
							$index = \array_search($options[$action], $items);
							if(isset($items[$index])){
								unset($items[$index]);
							}
							if(!empty($items)){
								$config->set('VOLUME_INFO_SEARCH_FOLDERS', \implode(";", $items));
							} else {
								$config->set('VOLUME_INFO_SEARCH_FOLDERS', null);
							}
							break 1;
						}
						break;
					}
					continue;
				}
				break;
			}
		}
		return false;
	}

	/**
	 * Set specyfic backup config attribute.
	 * @param IniFile $backup_config Backup instance config.
	 * @param string $attribute_id
	 * @return void
	 */
	public function set_backup_attribute(string &$backup_config_path, IniFile &$backup_config, string $attribute_id) : bool {
		switch(\strtoupper($attribute_id)){
			case '#': {
				if($backup_config->is_changed()) $backup_config->save();
				return true;
			}
			case '01': {
				while(true){
					$value = $this->core->get_input("Backup name: ");
					if($value == '#') return false;
					$length = \strlen($value);
					if($length < 3 || $length > 64){
						$this->core->echo("The value must be between 3 and 64 characters long.");
						continue;
					}
					if($value === $backup_config->get('NGC_VM_BACKUP_NAME')){
						$this->core->echo("The new name must be different from the old one.");
						continue;
					}
					$same_file = false;
					if($this->core->get_system_type() == SYSTEM_TYPE_WINDOWS){
						if(\mb_strtolower($value) === \mb_strtolower($backup_config->get('NGC_VM_BACKUP_NAME'))){
							$same_file = true;
						}
					}
					$new_config_path = $this->core->get_path("{$this->core->path_config_backup}/$value.ini");
					if(\file_exists($new_config_path) && !$same_file){
						$this->core->echo("A file with the specified name already exists");
						continue;
					}
					$backup_config->set('NGC_VM_BACKUP_NAME', $value);
					$this->core->echo("Save config for \"$backup_config_path\"");
					$backup_config->save();
					$this->core->echo("Rename \"$backup_config_path\" to \"$new_config_path\"");
					$this->core->move($backup_config_path, $new_config_path);
					$backup_config_path = $new_config_path;
					$backup_config = new IniFile($new_config_path, true);
					$this->core->pause("Operation done, press any key to back to editor");
					break;
				}
				break;
			}
			case '02': {
				$this->core->echo("Value must be valid url or empty for disable.");
				$value = $this->core->get_input("cURL callback: ");
				if($value == '#') return false;
				if(empty($value)) $value = null;
				$backup_config->set('NGC_VM_CURL_CALLBACK', $value);
				break;
			}
			case '03': {
				$backup_config->set('NGC_VM_MIRROR_MODE', $this->core->get_confirm("Mirror mode (Y/N): "));
				break;
			}
			case '04': {
				$backup_config->set('NGC_VM_CLEAR_EMPTY_FOLDERS', $this->core->get_confirm("Clear empty folders (Y/N): "));
				break;
			}
			case '05': {
				$backup_config->set('NGC_VM_CLEAR_UNKNOWN_FILES', $this->core->get_confirm("Clear unknown files (Y/N): "));
				break;
			}
			case '06': {
				$backup_config->set('NGC_VM_HIDE_IN_SELECTION', $this->core->get_confirm("Hide in selection (Y/N): "));
				break;
			}
			case '07': {
				$backup_config->set('NGC_VM_PAUSE_BEFORE_COPY_NEW_ELEMENTS', $this->core->get_confirm("Pause before copy new elements (Y/N): "));
				break;
			}
			case '08': {
				$value = $this->core->get_input_bytes_size("Max allocation size (0 - Whole disk space): ", true);
				if($value === false) return false;
				$backup_config->set('NGC_VM_MAX_ALLOCATION_SIZE', $value);
				break;
			}
			case 'F1': {
				while(true){
					$this->core->echo();
					$this->core->print_help([
						'Actions:',
						'1 - Add volume to sources',
						'2 - Delete volume from sources',
						'# - Back to config editor',
					]);
					$action = $this->core->get_input("Action: ");
					$this->core->echo();
					if($action == '#'){
						break;
					} elseif($action == '1'){
						$except = $this->get_backup_except($backup_config);
						$disk = $this->select_volume("Volume: ", true, true, $except);
						if($disk === false) break;
						$volume_config = $this->get_volume_config($disk);
						if($volume_config === false){
							$this->core->pause("Press any key to back to select action");
							continue;
						}
						$raw = $backup_config->get('NGC_VM_SOURCE');
						if(!\is_null($raw)){
							$volume_ids = \explode(";", $raw);
						} else {
							$volume_ids = [];
						}
						$volume_ids[] = $volume_config->get('volume_id');
						if(!empty($volume_ids)){
							$backup_config->set('NGC_VM_SOURCE', \implode(";", $volume_ids));
						} else {
							$backup_config->set('NGC_VM_SOURCE', null);
						}
						break;
					} elseif($action == '2'){
						$data_table = [];
						$raw = $backup_config->get('NGC_VM_SOURCE');
						$id = 0;

						if(!\is_null($raw)){
							$volume_ids = \explode(";", $raw);
						} else {
							$volume_ids = [];
						}
						foreach($volume_ids as $volume_id){
							$data_table[] = [$id, "- ".$this->cache_volume_name->get($volume_id, $volume_id)];
							$options[$id] = $volume_id;
							$id++;
						}
						unset($volume_id);

						$this->core->echo("Volumes:");
						$this->core->print_data_table($this->core->get_data_table($data_table));
						$this->core->echo();

						while(true){
							$action = $this->core->get_input("Volume: ");
							if($action == '#') break 1;
							if(!isset($options[$action])) continue 1;
							$index = \array_search($options[$action], $volume_ids);
							if(isset($volume_ids[$index])){
								unset($volume_ids[$index]);
							}
							if(!empty($volume_ids)){
								$backup_config->set('NGC_VM_SOURCE', \implode(";", $volume_ids));
							} else {
								$backup_config->set('NGC_VM_SOURCE', null);
							}
							break 1;
						}
						break;
					}
					continue;
				}
				break;
			}
			case 'F2': {
				while(true){
					$this->core->echo();
					$this->core->print_help([
						'Actions:',
						'1 - Add volume to destinations',
						'2 - Delete volume from destinations',
						'# - Back to config editor',
					]);
					$action = $this->core->get_input("Action: ");
					$this->core->echo();
					if($action == '#'){
						break;
					} elseif($action == '1'){
						$except = $this->get_backup_except($backup_config);
						$disk = $this->select_volume("Volume: ", true, true, $except);
						if($disk === false) break;
						$volume_config = $this->get_volume_config($disk);
						if($volume_config === false){
							$this->core->pause("Press any key to back to select action");
							continue;
						}
						$raw = $backup_config->get('NGC_VM_DESTINATION');
						if(!\is_null($raw)){
							$volume_ids = \explode(";", $raw);
						} else {
							$volume_ids = [];
						}
						$volume_ids[] = $volume_config->get('volume_id');
						if(!empty($volume_ids)){
							$backup_config->set('NGC_VM_DESTINATION', \implode(";", $volume_ids));
						} else {
							$backup_config->set('NGC_VM_DESTINATION', null);
						}
						break;
					} elseif($action == '2'){
						$data_table = [];
						$id = 0;
						$raw = $backup_config->get('NGC_VM_DESTINATION');
						
						if(!\is_null($raw)){
							$volume_ids = \explode(";", $raw);
						} else {
							$volume_ids = [];
						}
						foreach($volume_ids as $volume_id){
							$data_table[] = [$id, "- ".$this->cache_volume_name->get($volume_id, $volume_id)];
							$options[$id] = $volume_id;
							$id++;
						}
						unset($volume_id);

						$this->core->echo("Volumes:");
						$this->core->print_data_table($this->core->get_data_table($data_table));
						$this->core->echo();

						while(true){
							$action = $this->core->get_input("Volume: ");
							if($action == '#') break 1;
							if(!isset($options[$action])) continue 1;
							$index = \array_search($options[$action], $volume_ids);
							if(isset($volume_ids[$index])){
								unset($volume_ids[$index]);
							}
							if(!empty($volume_ids)){
								$backup_config->set('NGC_VM_DESTINATION', \implode(";", $volume_ids));
							} else {
								$backup_config->set('NGC_VM_DESTINATION', null);
							}
							break 1;
						}
						break;
					}
					continue;
				}
				break;
			}
		}
		return false;
	}

	/**
	 * Set specyfic volume config attribute.
	 * @param string $disk
	 * @param string $attribute_id
	 * @param IniFile $volume_config Volume config.
	 * @param VI $integrity Volume integrity instance.
	 * @return bool
	 */
	public function set_volume_attribute(string $disk, string $attribute_id, IniFile $volume_config, VI $integrity) : bool {
		$volume_id = $volume_config->get('volume_id');
		switch(\strtoupper($attribute_id)){
			case '#': {
				return true;
			}
			case 'V1': {
				while(true){
					$value = $this->core->get_input("Volume group: ");
					if($value == '#') return false;
					$length = \strlen($value);
					if($length < 3 || $length > 64){
						$this->core->echo("The value must be between 3 and 64 characters long.");
						continue;
					}
					$volume_config->update(['group_name' => $value], true);
					$integrity->set_volume_group($value);
					$this->cache_volume_name->set($volume_id, $integrity->get_volume_group()." > ".$integrity->get_volume_name());
					$this->cache_volume_name->save();
					break;
				}
				break;
			}
			case 'V2': {
				while(true){
					$value = $this->core->get_input("Volume name: ");
					if($value == '#') return false;
					$length = \strlen($value);
					if($length < 3 || $length > 64){
						$this->core->echo("The value must be between 3 and 64 characters long.");
						continue;
					}
					$volume_config->update(['name' => $value], true);
					$integrity->set_volume_name($value);
					$this->cache_volume_name->set($volume_id, $integrity->get_volume_group()." > ".$integrity->get_volume_name());
					$this->cache_volume_name->save();
					break;
				}
				break;
			}
			case 'D1': {
				while(true){
					$value = $this->core->get_input("Device computer name: ");
					if($value == '#') return false;
					$length = \strlen($value);
					if($length < 3 || $length > 64){
						$this->core->echo("The value must be between 3 and 64 characters long.");
						continue;
					}
					$integrity->set_device_computer_name($value);
					break;
				}
				break;
			}
			case 'D2': {
				while(true){
					$value = $this->core->get_input("Device model: ");
					if($value == '#') return false;
					$length = \strlen($value);
					if($length < 3 || $length > 64){
						$this->core->echo("The value must be between 3 and 64 characters long.");
						continue;
					}
					$integrity->set_device_model($value);
					break;
				}
				break;
			}
			case 'D3': {
				while(true){
					$value = $this->core->get_input("Device serial: ");
					if($value == '#') return false;
					$length = \strlen($value);
					if($length < 3 || $length > 64){
						$this->core->echo("The value must be between 3 and 64 characters long.");
						continue;
					}
					$integrity->set_device_serial($value);
					break;
				}
				break;
			}
			case 'D4': {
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
					$integrity->set_device_technology(VD::$disk_technologies[$index]);
					break;
				}
				break;
			}
			case 'D5': {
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
					$integrity->set_device_type(VD::$disk_types[$index]);
					break;
				}
				break;
			}
			case 'D6': {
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
					$integrity->set_device_encryption(VD::$encryption_levels[$index]);
					break;
				}
				break;
			}
			case 'D7': {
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
					$integrity->set_device_hash_algorithm($device_hash_keys[$index]);
					break;
				}
				break;
			}
			case 'C1': {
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
					$integrity->set_action_on_corrupted(VD::$action_on_corrupted[$index]);
					break;
				}
				break;
			}
			case 'C2': {
				$this->core->echo("Value must be valid url or empty for disable.");
				$value = $this->core->get_input("cURL callback: ");
				if($value == '#') return false;
				if(empty($value)) $value = null;
				$volume_config->update(['NGC_VM_CURL_CALLBACK' => $value], true);
				$integrity->set_curl_callback($value);
				break;
			}
			case 'C3': {
				while(true){
					$this->core->echo();
					$this->core->echo("Options:");
					foreach(VD::$order_types as $type_id => $type_name){
						$this->core->echo("$type_id - $type_name");
					}
					$this->core->echo();
					$index = $this->core->get_input("Data order: ");
					if($index == '#') return false;
					if(!isset(VD::$order_types[$index])) continue;
					$integrity->set_data_order(VD::$order_types[$index]);
					break;
				}
				break;
			}
			case 'C4': {
				while(true){
					$this->core->echo();
					$this->core->echo("Options:");
					foreach(VD::$order_columns as $type_id => $type_name){
						$this->core->echo("$type_id - $type_name");
					}
					$this->core->echo();
					$index = $this->core->get_input("Data order by: ");
					if($index == '#') return false;
					if(!isset(VD::$order_columns[$index])) continue;
					$integrity->set_data_order_by(VD::$order_columns[$index]);
					break;
				}
				break;
			}
			case 'C5': {
				$value = $this->core->get_input_integer("Checksum deprecation days: ");
				if($value === false) return false;
				$integrity->set_deprecation_days($value);
				break;
			}
			case 'S1': {
				$value = $this->core->get_input_bytes_size("Minimum database size: ");
				if($value === false) return false;
				$integrity->set_minimum_db_size($value);
				break;
			}
			case 'S2': {
				$value = $this->core->get_input_bytes_size("Reservation size: ");
				if($value === false) return false;
				$integrity->set_reservation_size($value);
				break;
			}
			case 'S3': {
				$value = $this->core->get_input_bytes_size("Max allocation size (0 - Whole disk space): ", true);
				if($value === false) return false;
				$integrity->set_max_allocation_size($value);
				break;
			}
			case 'T1': {
				$value = $this->core->get_input_integer("Trash clean after days (0 - disabled): ", 0);
				if($value === false) return false;
				$integrity->set_trash_clean_after_days($value);
				break;
			}
			case 'T2': {
				$integrity->set_follow_symlinks($this->core->get_confirm("Follow symlinks (Y/N): "));
				break;
			}
			case 'T3': {
				$integrity->set_is_original($this->core->get_confirm("Is original (Y/N): "));
				break;
			}
			case 'T4': {
				$integrity->set_windows_path_restriction($this->core->get_confirm("Windows path restriction (Y/N): "));
				break;
			}
			case 'T5': {
				$integrity->set_update_validation_date_on_copy($this->core->get_confirm("Update validation date on copy (Y/N): "));
				break;
			}
			case 'F1': {
				$this->folders_editor($disk);
				break;
			}
		}
		return false;
	}

	/**
	 * Retrieves information for a specific volume by its ID.
	 * @param string $volume_id The ID of the volume to retrieve information for.
	 * @return object|null An object containing volume information (path, name) or null if not found.
	 */
	public function get_volume_info(string $volume_id) : ?object {
		$cached_path = $this->cache_volume_path->get($volume_id);
		if(!\is_null($cached_path)){
			$data = [];
			$this->search_volumes($data, $cached_path, true);
			if(isset($data[$volume_id])){
				return $data[$volume_id];
			}
		}
		$volumes = $this->get_volumes();
		return $volumes[$volume_id] ?? null;
	}

	/**
	 * Retrieves the path of a volume by its ID.
	 * @param string $volume_id The ID of the volume to retrieve the path for.
	 * @return string|null The path of the volume or null if not found.
	 */
	public function get_path_by_volume_id(string $volume_id) : ?string {
		$info = $this->get_volume_info($volume_id);
		if(\is_null($info)) return null;
		return $info->path;
	}

	/**
	 * Retrieves a list of all detected volumes.
	 * @param bool $with_config If true, the IniFile object for the volume's configuration will be included.
	 * @return array An associative array where keys are volume IDs and values are objects containing volume information.
	 */
	public function get_volumes(bool $with_config = false) : array {
		$data = [];
		if($this->core->get_system_type() == SYSTEM_TYPE_WINDOWS){
			foreach($this->core->drives as $letter){
				if($this->search_volumes($data, "$letter:", $with_config) == 0){
					$items = $this->core->get_folders("$letter:", false, false);
					foreach($items as $item){
						$this->search_volumes($data, $this->core->get_path($item), $with_config);
					}
				}
			}
		}
		if(!\is_null($this->search_folders)){
			foreach($this->search_folders as $search_folder){
				if(!\file_exists($search_folder)) continue;
				foreach($this->core->get_folders($search_folder, false, false) as $folders){
					if($this->search_volumes($data, $folders, $with_config) == 0){
						$items = $this->core->get_folders($folders, false, false);
						foreach($items as $item){
							$this->search_volumes($data, $this->core->get_path($item), $with_config);
						}
					}
				}
			}
		}
		foreach($data as $volume_id => $volume_data){
			$this->cache_volume_path->set($volume_id, $volume_data->path);
			$this->cache_volume_name->set($volume_id, "$volume_data->group_name > $volume_data->name");
		}
		if($this->cache_volume_path->is_changed()){
			$this->cache_volume_path->save();
		}
		if($this->cache_volume_name->is_changed()){
			$this->cache_volume_name->save();
		}
		\uasort($data, function(object $a, object $b) : int {
			$group_cmp = \strcmp((string)$a->group_name, (string)$b->group_name);
			if($group_cmp !== 0){
				return $group_cmp;
			}
			return \strcmp((string)$a->name, (string)$b->name);
		});
		return $data;
	}

	/**
	 * Print statistics for specified volume integrity instance.
	 * @param VolumeIntegrity $integrity Volume integrity instance.
	 * @return void
	 */
	public function print_volume_statistics(VolumeIntegrity $integrity) : void {
		$max_allocation_size = $integrity->get_max_allocation_size();
		if(\is_null($max_allocation_size)){
			$volume_size_total = '-';
		} elseif($max_allocation_size > 0){
			$volume_size_total = $this->core->format_bytes($max_allocation_size, 2, false);
		} else {
			$volume_size_total = 'NO';
		}
		if($this->core->json){
			$this->core->json([
				'volume_id' => $integrity->get_volume_id(),
				'volume_version' => $integrity->get_volume_db_version(),
				'volume_group' => $integrity->get_volume_group(),
				'volume_name' => $integrity->get_volume_name(),
				'device_computer_name' => $integrity->get_device_computer_name(),
				'device_model' => $integrity->get_device_model(),
				'device_serial' => $integrity->get_device_serial(),
				'device_encryption' => $integrity->get_device_encryption(),
				'device_technology' => $integrity->get_device_technology(),
				'device_type' => $integrity->get_device_type(),
				'device_hash_algorithm' => $integrity->get_device_hash_algorithm(),
				'checksum_deprecation_days' => $integrity->get_deprecation_days(),
				'database_size' => $integrity->get_file_size(),
				'minimum_database_size' => $integrity->get_minimum_db_size(),
				'reservation_size' => $integrity->get_reservation_size(),
				'max_allocation size' => $volume_size_total,
				'items_size' => $integrity->get_volume_size(),
				'items_quantity' => $integrity->get_volume_items_quantity(),
				'is_original' => $integrity->get_is_original() ? true : false,
				'last_validation_date' => $integrity->get_last_validation_date(),
				'last_validation_status' => $integrity->get_last_validation_status(),
				'error' => false,
			]);
		} else {
			$this->core->echo();
			$this->core->print_data_table($this->core->get_data_table([
				["Volume ID:", $integrity->get_volume_id()],
				["Volume version:", $integrity->get_volume_db_version()],
				["Volume group:", $integrity->get_volume_group()],
				["Volume name:", $integrity->get_volume_name()],
				["Device computer name:", $integrity->get_device_computer_name()],
				["Device model:", $integrity->get_device_model()],
				["Device serial:", $integrity->get_device_serial()],
				["Device encryption:", $integrity->get_device_encryption()],
				["Device technology:", $integrity->get_device_technology()],
				["Device type:", $integrity->get_device_type()],
				["Device hash algorithm:", VD::$device_hash_names[$integrity->get_device_hash_algorithm()]],
				["Checksum deprecation days:", $integrity->get_deprecation_days()],
				["Database size:", $this->core->format_bytes($integrity->get_file_size(), 2, false)],
				["Minimum database size:", $this->core->format_bytes($integrity->get_minimum_db_size(), 2, false)],
				["Reservation size:", $this->core->format_bytes($integrity->get_reservation_size(), 2, false)],
				["Max allocation size:", $volume_size_total],
				["Items size:", $this->core->format_bytes($integrity->get_volume_size(), 2, false)],
				["Items quantity:", \number_format($integrity->get_volume_items_quantity(), 0, ".", " ")],
				["Is original:", $integrity->get_is_original() ? 'YES' : 'NO'],
				["Last validation date:", $integrity->get_last_validation_date()],
				["Last validation status:", $integrity->get_last_validation_status()],
			]));
			$this->core->echo();
		}
	}

	/**
	 * Print statistics for specified backup instance.
	 * @param array $integrity_db Integrity informations.
	 * @param array $sources Source volumes.
	 * @param array $destinations Destination volumes.
	 * @param IniFile $backup_config Backup instance config.
	 * @return void
	 */
	public function print_backup_statistics(array &$integrity_db, array $sources, array $destinations, IniFile $backup_config) : void {
		$total = (object)[
			'source' => (object)[
				'quantity' => 0,
				'max_allocation_size' => 0,
				'minimum_db_size' => 0,
				'reservation_size' => 0,
				'volume_size' => 0,
				'volume_items' => 0,
				'integrity_file_size' => 0,
			],
			'destination' => (object)[
				'quantity' => 0,
				'max_allocation_size' => 0,
				'minimum_db_size' => 0,
				'reservation_size' => 0,
				'volume_size' => 0,
				'volume_items' => 0,
				'integrity_file_size' => 0,
			],
		];
		foreach($sources as $source){
			$total->source->minimum_db_size += $integrity_db[$source->internal_id]->get_minimum_db_size();
			$total->source->reservation_size += $integrity_db[$source->internal_id]->get_reservation_size();
			$total->source->max_allocation_size += $integrity_db[$source->internal_id]->get_max_allocation_size();
			$total->source->volume_size += $integrity_db[$source->internal_id]->get_volume_size();
			$total->source->volume_items += $integrity_db[$source->internal_id]->get_volume_items_quantity();
			$total->source->integrity_file_size += $integrity_db[$source->internal_id]->get_file_size();
			$total->source->quantity++;
		}
		unset($sources, $source);

		foreach($destinations as $destination){
			$total->destination->minimum_db_size += $integrity_db[$destination->internal_id]->get_minimum_db_size();
			$total->destination->reservation_size += $integrity_db[$destination->internal_id]->get_reservation_size();
			$total->destination->max_allocation_size += $integrity_db[$destination->internal_id]->get_max_allocation_size();
			$total->destination->volume_size += $integrity_db[$destination->internal_id]->get_volume_size();
			$total->destination->volume_items += $integrity_db[$destination->internal_id]->get_volume_items_quantity();
			$total->destination->integrity_file_size += $integrity_db[$destination->internal_id]->get_file_size();
			$total->destination->quantity++;
		}
		unset($destinations, $destination);

		if($this->core->json){
			$this->core->json([
				'general' => [
					'last_backup_date' => $backup_config->get('NGC_VM_LAST_BACKUP_DATE', null),
					'last_backup_computer' => $backup_config->get('NGC_VM_LAST_BACKUP_COMPUTER', null),
					'last_backup_user' => $backup_config->get('NGC_VM_LAST_BACKUP_USER', null),
					'unable_to_copy_bytes' => $backup_config->get('NGC_VM_UNABLE_TO_COPY_BYTES', 0),
					'unable_to_copy_quantity' => $backup_config->get('NGC_VM_UNABLE_TO_COPY_QUANTITY', 0),
					'unable_to_allocate_bytes' => $backup_config->get('NGC_VM_UNABLE_TO_ALLOCATE_BYTES', 0),
					'unable_to_allocate_quantity' => $backup_config->get('NGC_VM_UNABLE_TO_ALLOCATE_QUANTITY', 0),
					'unable_to_trash_bytes' => $backup_config->get('NGC_VM_UNABLE_TO_TRASH_BYTES', 0),
					'unable_to_trash_quantity' => $backup_config->get('NGC_VM_UNABLE_TO_TRASH_QUANTITY', 0),
				],
				'source' => [
					'database_size' => $total->source->integrity_file_size,
					'minimum_database_size' => $total->source->minimum_db_size,
					'reservation_size' => $total->source->reservation_size,
					'max_allocation_size' => $total->source->max_allocation_size,
					'items_size' => $total->source->volume_size,
					'items_quantity' => $total->source->volume_items,
				],
				'destination' => [
					'database_size' => $total->destination->integrity_file_size,
					'minimum_database_size' => $total->destination->minimum_db_size,
					'reservation_size' => $total->destination->reservation_size,
					'max_allocation_size' => $total->destination->max_allocation_size,
					'items_size' => $total->destination->volume_size,
					'items_quantity' => $total->destination->volume_items,
				],
				'error' => false,
			]);
		} else {
			$data_table = [
				["General"],
				["Last backup date:", $backup_config->get('NGC_VM_LAST_BACKUP_DATE', 'Unknown')],
				["Last backup computer:", $backup_config->get('NGC_VM_LAST_BACKUP_COMPUTER', 'Unknown')],
				["Last backup user:", $backup_config->get('NGC_VM_LAST_BACKUP_USER', 'Unknown')],
				["Unable to copy (Bytes):", $this->core->format_bytes($backup_config->get('NGC_VM_UNABLE_TO_COPY_BYTES', 0), 2, false)],
				["Unable to copy (Quantity):", \number_format($backup_config->get('NGC_VM_UNABLE_TO_COPY_QUANTITY', 0), 0, ".", " ")],
				["Unable to allocate (Bytes):", $this->core->format_bytes($backup_config->get('NGC_VM_UNABLE_TO_ALLOCATE_BYTES', 0), 2, false)],
				["Unable to allocate (Quantity):", \number_format($backup_config->get('NGC_VM_UNABLE_TO_ALLOCATE_QUANTITY', 0), 0, ".", " ")],
				["Unable to trash (Bytes):", $this->core->format_bytes($backup_config->get('NGC_VM_UNABLE_TO_TRASH_BYTES', 0), 2, false)],
				["Unable to trash (Quantity):", \number_format($backup_config->get('NGC_VM_UNABLE_TO_TRASH_QUANTITY', 0), 0, ".", " ")],
				[""],
				["Source"],
				["Volumes:", $total->source->quantity],
				["Database size:", $this->core->format_bytes($total->source->integrity_file_size, 2, false)],
				["Minimum database size:", ($this->core->format_bytes($total->source->minimum_db_size, 2, false))],
				["Reservation size:", ($this->core->format_bytes($total->source->reservation_size, 2, false))],
				["Max allocation size:", ($this->core->format_bytes($total->source->max_allocation_size, 2, false))],
				["Items size:", ($this->core->format_bytes($total->source->volume_size, 2, false))],
				["Items quantity:", \number_format($total->source->volume_items, 0, ".", " ")],
				[""],
				["Destination"],
				["Volumes:", $total->destination->quantity],
				["Database size:", $this->core->format_bytes($total->destination->integrity_file_size, 2, false)],
				["Minimum database size:", ($this->core->format_bytes($total->destination->minimum_db_size, 2, false))],
				["Reservation size:", ($this->core->format_bytes($total->destination->reservation_size, 2, false))],
				["Max allocation size:", ($this->core->format_bytes($total->destination->max_allocation_size, 2, false))],
				["Items size:", ($this->core->format_bytes($total->destination->volume_size, 2, false))],
				["Items quantity:", \number_format($total->destination->volume_items, 0, ".", " ")],
			];
			$this->core->echo();
			$this->core->print_data_table($this->core->get_data_table($data_table));
			$this->core->echo();
		}
	}

	/**
	 * Gets backup volumes except.
	 * @param IniFile $backup_config Backup instance config.
	 * @return array All path are not allowed to use again in backup instance.
	 */
	public function get_backup_except(IniFile $backup_config) : array {
		$except = [];
		$volumes = $this->get_volumes();
		$raw = $backup_config->get('NGC_VM_SOURCE');
		if(!\is_null($raw)){
			$volume_ids = \explode(";", $raw);
			foreach($volume_ids as $volume_id){
				if(isset($volumes[$volume_id])){
					$except[] = $volumes[$volume_id]->path;
				}
			}
		}
		$raw = $backup_config->get('NGC_VM_DESTINATION');
		if(!\is_null($raw)){
			$volume_ids = \explode(";", $raw);
			foreach($volume_ids as $volume_id){
				if(isset($volumes[$volume_id])){
					$except[] = $volumes[$volume_id]->path;
				}
			}
		}
		return $except;
	}

	/**
	 * Searches for volume information within a given path.
	 * This private method checks if a ".Volume/VolumeInfo.ini" file exists in the specified path,
	 * extracts volume information, and adds it to the provided data array.
	 * @param array $data The array to populate with volume information.
	 * @param string $path The path to search for volume information.
	 * @param bool $with_config If true, the IniFile object for the volume's configuration will be included.
	 * @return int The number of volumes found in the given path (0 or 1).
	 */
	private function search_volumes(array &$data, string $path, bool $with_config) : int {
		$count = 0;
		$ini_file = $this->core->get_path("$path/$this->path_volume_info");
		if(\file_exists($ini_file)){
			$ini = new IniFile($ini_file);
			$volume_id = $ini->get('volume_id');
			$item = [
				'path' => $path,
				'name' => $ini->get('name'),
				'group_name' => $ini->get('group_name'),
			];
			if($with_config) $item['config'] = $ini;
			$data[$volume_id] = (object)$item;
			$count++;
		}
		return $count;
	}

}
?>