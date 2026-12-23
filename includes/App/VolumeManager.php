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

namespace App;

use finfo;
use Exception;
use ErrorException;
use Throwable;
use NGC\Core\Logs;
use NGC\Core\Core;
use NGC\Core\IniFile;
use App\Tools\BackupCompact;
use App\Tools\BackupEditConfig;
use App\Tools\BackupGetList;
use App\Tools\BackupMake;
use App\Tools\BackupSendStatus;
use App\Tools\BackupStatistic;
use App\Tools\GeneralAbortOperation;
use App\Tools\GeneralEditConfig;
use App\Tools\GeneralGetOperationsList;
use App\Tools\VolumeCheckDuplicates;
use App\Tools\VolumeCleanupTrash;
use App\Tools\VolumeDataCopy;
use App\Tools\VolumeDataMove;
use App\Tools\VolumeEditConfig;
use App\Tools\VolumeGetList;
use App\Tools\VolumeGetPath;
use App\Tools\VolumeIdentify;
use App\Tools\VolumeListFiles;
use App\Tools\VolumeRegister;
use App\Tools\VolumeSendStatus;
use App\Tools\VolumeStatistic;
use App\Tools\VolumeStatisticOffline;
use App\Tools\VolumeUpdateMeta;
use App\Tools\VolumeValidateFiles;
use App\Services\VolumeDictionary as VD;
use App\Services\VolumeService;

/**
 * Class VolumeManager
 * Main VolumeManager class for NGC Volume Manager.
 */
final class VolumeManager extends Core {

	/**
	 * Application identifier/code.
	 * @var string
	 */
	public string $app_code = "NGC-VOLUME-MANAGER";

	/**
	 * Application name.
	 * @var string
	 */
	public string $app_name = "NGC Volume Manager";

	/**
	 * Application version.
	 * @var string
	 */
	public string $version = "2.8.2";

	/**
	 * Application data directory path.
	 * @var ?string
	 */
	public ?string $app_data = null;

	/**
	 * Path to volume information directory.
	 * @var ?string
	 */
	public ?string $path_volume_info = null;

	/**
	 * Path to magic MIME type database.
	 * @var ?string
	 */
	public ?string $path_magic_database = null;

	/**
	 * Path to toolkit configuration file.
	 * @var ?string
	 */
	public ?string $path_config_toolkit = null;

	/**
	 * Path to backup configurations directory.
	 * @var ?string
	 */
	public ?string $path_config_backup = null;

	/**
	 * Abort flag.
	 * @var bool
	 */
	public bool $abort = false;

	/**
	 * Debug flag.
	 * @var bool
	 */
	public bool $debug = false;

	/**
	 * Whether running in interactive mode.
	 * @var bool
	 */
	public bool $interactive = true;

	/**
	 * Volume management service instance.
	 * @var VolumeService
	 */
	public VolumeService $manager;

	/**
	 * Current magic database version.
	 * @var string
	 */
	public string $magic_version = '2026-11-21';

	/**
	 * File info data cache.
	 * @var finfo|null
	 */
	private ?finfo $file_info = null;

	/**
	 * Tools data for CLI.
	 * @var array
	 */
	private array $tools_cli = [];

	/**
	 * Determine if logs are prepared.
	 * @var bool
	 */
	private bool $logs_prepared = false;

	/**
	 * JSON format.
	 * @var bool
	 */
	public bool $json = false;

	/**
	 * Default config.
	 * @var IniFile
	 */
	public IniFile $config_default;

	/**
	 * Constructor.
	 * @param array $arguments The command line arguments.
	 */
	public function __construct(array $arguments, bool $debug, string $php_version){
		parent::__construct($arguments);
		$this->debug = $debug;
		$this->require_utilities();
		if($this->abort) return;
		foreach($this->arguments as $k => $v){
			if($v == '--json'){
				$this->json = true;
				unset($this->arguments[$k]);
			}
		}

		$this->config_default = new IniFile();
		$config_system = new IniFile();

		$this->config_default->update([
			'LOG_ERROR' => true,
			'LOG_EVENT' => true,
			'OPEN_LOG_EVENT' => false,
			'OPEN_LOG_ERROR' => true,
			'OPEN_FILE_BINARY' => null,
			'WRITE_BUFFER_SIZE' => 64 * 1024, // 64 KiB
			'HTTP_VERSION' => CURL_HTTP_VERSION_1_1,
			'LOGS_CLEAN_AFTER_DAYS' => 0,
			'PATH_VOLUME_INFO' => null,
			'MAGIC_VERSION' => null,
		]);
		switch($this->get_system_type()){
			case SYSTEM_TYPE_WINDOWS: {
				$config_system->update([
					'DATA_FOLDER' => "%LOCALAPPDATA%\\{$this->app_code}\\Data",
					'LOG_FOLDER' => "%LOCALAPPDATA%\\{$this->app_code}\\Logs",
					'VOLUME_INFO_SEARCH_FOLDERS' => null,
				]);
				$this->app_data = $this->get_path($this->get_variable("%LOCALAPPDATA%")."/{$this->app_code}");
				break;
			}
			case SYSTEM_TYPE_LINUX: {
				$config_system->update([
					'DATA_FOLDER' => "\$HOME/.config/{$this->app_code}/Data",
					'LOG_FOLDER' => "\$HOME/.local/share/{$this->app_code}",
					'VOLUME_INFO_SEARCH_FOLDERS' => '/media;/mnt',
				]);
				$this->app_data = $this->get_path($this->get_variable("\$HOME")."/.config/{$this->app_code}");
				break;
			}
			case SYSTEM_TYPE_MACOS: {
				$config_system->update([
					'DATA_FOLDER' => "\$HOME/Library/Application Support/{$this->app_code}/Data",
					'LOG_FOLDER' => "\$HOME/Library/Logs/{$this->app_code}",
					'VOLUME_INFO_SEARCH_FOLDERS' => '/media;/mnt',
				]);
				$this->app_data = $this->get_path($this->get_variable("\$HOME")."/Library/Application Support/{$this->app_code}");
				break;
			}
		}

		$this->path_config_toolkit = $this->get_path("{$this->app_data}/config.ini");
		$this->path_config_backup = $this->get_path("{$this->app_data}/BackupConfig");
		$this->path_volume_info = $this->get_path("{$this->app_data}/VolumeInfo");
		
		$this->path_magic_database = $this->get_path("{$this->app_data}/magic.text");

		$this->config_default->update($config_system->get_all());

		$this->logo = "\r\n$this->app_name v$this->version by Abyss Morgan\r\n";
		$changed = false;

		if(!\file_exists($this->app_data)){
			\mkdir($this->app_data);
		}
		if(!\file_exists($this->path_config_backup)){
			\mkdir($this->path_config_backup);
		}
		if(!\file_exists($this->path_volume_info)){
			\mkdir($this->path_volume_info);
		}

		$this->config = new IniFile($this->path_config_toolkit, true);

		if(\gettype($this->config->get('WRITE_BUFFER_SIZE')) == 'string'){
			$this->config->unset('WRITE_BUFFER_SIZE');
		}

		foreach($this->config_default->get_all() as $key => $value){
			if(!$this->config->is_set($key)){
				$this->config->set($key, $value);
				$changed = true;
			}
		}

		if($this->config->get('MAGIC_VERSION') !== "$this->magic_version@$php_version" || !\file_exists($this->path_magic_database)){
			if(isset($GLOBALS['NGC_BINARY'])){
				\file_put_contents($this->path_magic_database, $GLOBALS['NGC_BINARY']->get_file('data/magic.bin'));
			} else {
				\file_put_contents($this->path_magic_database, \file_get_contents($this->get_path("includes/data/magic@$php_version.bin")));
			}
			$this->config->set('MAGIC_VERSION', "$this->magic_version@$php_version");
			$changed = true;
		}
		$this->file_info = \finfo_open(FILEINFO_MIME_TYPE, $this->path_magic_database);

		if($changed){
			$this->config->save();
		}
		$keys = [
			'LOG_FOLDER',
			'DATA_FOLDER',
		];
		foreach($keys as $key){
			$this->config->set($key, $this->get_variable($this->config->get($key)));
			if(!$this->is_valid_path($this->config->get($key))){
				$this->config->set($key, $this->get_variable($this->config_default->get($key)));
			}
		}

		if(\file_exists($this->config->get('LOG_FOLDER'))){
			$this->cleanup_logs_folder($this->config->get('LOG_FOLDER'), $this->config->get('LOGS_CLEAN_AFTER_DAYS'));
		}
		
		$this->config->set('COLOR', 'XX');

		$this->config_default->close();

		$this->manager = new VolumeService($this);

		\register_shutdown_function(function() : void {
			$this->delete($this->manager->file_abort, false);
		});

		\set_error_handler(function(int $severity, string $message, string $file, int $line) : bool {
			if(!(\error_reporting() & $severity)) return false;
			throw new ErrorException($message, 0, $severity, $file, $line);
		});

		\set_exception_handler(function(Throwable $e) : void {
			if(!\is_null($this->tool) && \method_exists($this->tool, 'exception_handler')){
				$this->tool->exception_handler($e);
			}
			if(!empty($this->command)) $data_table[] = ["Command:", $this->command];
			if(!empty($this->arguments)) $data_table[] = ["Arguments:", \implode("\x20", $this->arguments)];
			$data_table[] = ["Tool:", $this->tool_name ?? 'Unknown'];
			$data_table[] = ["Error:", $e->getMessage()];
			if($this->debug){
				$data_table[] = ["File:", $e->getFile()];
				$data_table[] = ["Line:", $e->getLine()];
			}
			$this->echo();
			$this->print_data_table($this->get_data_table($data_table));
			$this->echo("Trace:");
			if($this->debug){
				$this->echo($e->getTraceAsString());
			} else {
				$this->echo($this->format_trace($e));
			}
			$this->echo();
		});

		\ini_set('memory_limit', -1);
	}

	/**
	 * Selects a tool.
	 * @return bool True if successful, false otherwise.
	 */
	public function select_tool() : bool {
		$this->clear();
		$this->title("$this->app_name v$this->version");
		$this->close_logs();
		$this->tool = null;
		$this->tool_name = '';
		$tools = $this->get_tools_interactive();
		$data_table = [];
		foreach($tools as $tool_key => $tool_data){
			$data_table[] = [$tool_key, "- {$tool_data['name']}"];
		}
		$data_table[] = ["#", "- Exit program"];
				
		$this->echo("Tools:");
		$this->print_data_table($this->get_data_table($data_table));
		$this->echo();

		$command = \mb_strtoupper($this->get_input("Tool: "));
		if(isset($tools[$command]) && !\is_null($tools[$command]['class'])){
			$this->tool = new $tools[$command]['class']($this);
			$this->set_tool($tools[$command]['name']);
			$this->clear(true);
			return $this->tool->interactive();
		} elseif($command == '#'){
			exit;
		}
		return false;
	}

	/**
	 * Main function.
	 * @return bool True if successful, false otherwise.
	 */
	public function main() : bool {
		$command = $this->command ?? '--interactive';
		$this->interactive = ($command == '--interactive');
		if($this->interactive){
			$this->json = false;
		}

		$this->register_tool_cli(GeneralAbortOperation::get_cli());
		$this->register_tool_cli(GeneralGetOperationsList::get_cli());
		$this->register_tool_cli(VolumeUpdateMeta::get_cli());
		$this->register_tool_cli(VolumeValidateFiles::get_cli());
		$this->register_tool_cli(VolumeCheckDuplicates::get_cli());
		$this->register_tool_cli(VolumeCleanupTrash::get_cli());
		$this->register_tool_cli(VolumeDataCopy::get_cli());
		$this->register_tool_cli(VolumeDataMove::get_cli());
		$this->register_tool_cli(VolumeGetList::get_cli());
		$this->register_tool_cli(VolumeGetPath::get_cli());
		$this->register_tool_cli(VolumeIdentify::get_cli());
		$this->register_tool_cli(VolumeListFiles::get_cli());
		$this->register_tool_cli(VolumeSendStatus::get_cli());
		$this->register_tool_cli(VolumeStatistic::get_cli());
		$this->register_tool_cli(VolumeStatisticOffline::get_cli());
		$this->register_tool_cli(BackupGetList::get_cli());
		$this->register_tool_cli(BackupMake::get_cli());
		$this->register_tool_cli(BackupSendStatus::get_cli());
		$this->register_tool_cli(BackupCompact::get_cli());
		$this->register_tool_cli(BackupStatistic::get_cli());

		$tools = $this->get_tools_cli();
		if(isset($tools[$command]) && !\is_null($tools[$command]['class'])){
			$this->tool = new $tools[$command]['class']($this);
			$this->set_tool($tools[$command]['name']);
			$response = $this->tool->cli();
			$this->manager->memory_clean();
			return $response;
		}

		switch($command){
			case '--interactive': {
				while(true){
					$this->select_tool();
				}
			}
			case '--help': {
				$this->print_cli_help();
				return true;
			}
			default: {
				$this->echo("Invalid command \"$command\", usage:");
				$this->print_cli_help();
				return true;
			}
		}
	}

	/**
	 * Clears the screen.
	 * @param bool $print_tool_name Determine if print tool name message.
	 * @return void
	 */
	public function clear(bool $print_tool_name = false) : void {
		if($this->interactive){
			parent::clear();
			if($print_tool_name){
				$this->echo("Tool: {$this->tool_name}");
				$this->echo("Enter # to back to the menu");
				$this->echo();
			}
		}
	}

	/**
	 * Sets the console window title (Windows only).
	 * @param string $title The title to set.
	 */
	public function title(string $title) : void {
		if($this->interactive){
			parent::title($title);
		}
	}

	/**
	 * Pauses the execution and waits for user input (e.g., "Press any key to continue...").
	 * @param ?string $message An optional message to display before pausing.
	 */
	public function pause(?string $message = null) : void {
		if($this->interactive){
			parent::pause($message);
		}
	}

	/**
	 * Requires utilities.
	 * @return void
	 */
	public function require_utilities() : void {
		if($this->get_system_type() == SYSTEM_TYPE_WINDOWS){
			$this->utilities_path = $this->get_path($this->get_variable("%PROGRAMFILES%")."/NGC-UTILITIES");
			$utilities = false;
			if(\file_exists($this->utilities_path)){
				$utilities_main = new IniFile($this->get_path("$this->utilities_path/main.ini"));
				$utilities_version = $utilities_main->get('APP_VERSION');
				if($utilities_version == $this->utilities_version){
					$utilities = true;
					$this->core_path = $this->get_path("$this->utilities_path/core/$utilities_version");
				}
			}

			if(!$utilities){
				$this->echo();
				$this->echo("Invalid NGC-UTILITIES version detected: v{$utilities_version} required: v$this->utilities_version");
				$this->echo();
				$this->pause();
				exit;
			}
		}
	}

	/**
	 * Retrieves the MIME type of a file from its path.
	 * @param string $path The path to the file.
	 * @return string|false The MIME type of the file, or false if the file does not exist or an error occurs.
	 */
	public function get_mime_type(string $path) : string|false {
		if(!\file_exists($path)) return false;
		try {
			$mime_type = @\finfo_file($this->file_info, $path);
		}
		catch(Exception $e){
			return false;
		}
		return \is_string($mime_type) ? \mb_strtolower($mime_type) : false;
	}

	/**
	 * Check if specyfic folder is writable.
	 * @param string $path The path to the folder.
	 * @return bool
	 */
	public function is_writable(string $path) : bool {
		$test_file = $path.DIRECTORY_SEPARATOR.'.write_test_'.\uniqid();
		$fp = @\fopen($test_file, 'w');
		if($fp === false){
			return false;
		}
		\fclose($fp);
		\unlink($test_file);
		return true;
	}

	/**
	 * Print CLI commands help.
	 * @return void
	 */
	public function print_cli_help() : void {
		$data_table = [];
		$tools = $this->get_tools_cli();
		foreach($tools as $command => $tool_data){
			$data_table[] = [$command, $tool_data['arguments']];
		}
		$this->print_data_table($this->get_data_table($data_table));
	}

	/**
	 * Gets tools data for interactive.
	 * @return array Tools data.
	 */
	public function get_tools_interactive() : array {
		return [
			'G1' => ['name' => GeneralAbortOperation::TOOL_NAME, 'class' => GeneralAbortOperation::class],
			'G2' => ['name' => GeneralEditConfig::TOOL_NAME, 'class' => GeneralEditConfig::class],
			'G3' => ['name' => GeneralGetOperationsList::TOOL_NAME, 'class' => GeneralGetOperationsList::class],

			'V1' => ['name' => VolumeRegister::TOOL_NAME, 'class' => VolumeRegister::class],
			'V2' => ['name' => VolumeEditConfig::TOOL_NAME, 'class' => VolumeEditConfig::class],
			'V3' => ['name' => VolumeUpdateMeta::TOOL_NAME, 'class' => VolumeUpdateMeta::class],
			'V4' => ['name' => VolumeValidateFiles::TOOL_NAME, 'class' => VolumeValidateFiles::class],
			'V5' => ['name' => VolumeCheckDuplicates::TOOL_NAME, 'class' => VolumeCheckDuplicates::class],
			'V6' => ['name' => VolumeDataCopy::TOOL_NAME, 'class' => VolumeDataCopy::class],
			'V7' => ['name' => VolumeDataMove::TOOL_NAME, 'class' => VolumeDataMove::class],
			'V8' => ['name' => VolumeStatistic::TOOL_NAME, 'class' => VolumeStatistic::class],
			'V9' => ['name' => VolumeStatisticOffline::TOOL_NAME, 'class' => VolumeStatisticOffline::class],
			'V10' => ['name' => VolumeSendStatus::TOOL_NAME, 'class' => VolumeSendStatus::class],
			'V11' => ['name' => VolumeGetList::TOOL_NAME, 'class' => VolumeGetList::class],
			'V12' => ['name' => VolumeCleanupTrash::TOOL_NAME, 'class' => VolumeCleanupTrash::class],
			'V13' => ['name' => VolumeListFiles::TOOL_NAME, 'class' => VolumeListFiles::class],

			'B1' => ['name' => BackupEditConfig::TOOL_NAME, 'class' => BackupEditConfig::class],
			'B2' => ['name' => BackupMake::TOOL_NAME, 'class' => BackupMake::class],
			'B3' => ['name' => BackupCompact::TOOL_NAME, 'class' => BackupCompact::class],
			'B4' => ['name' => BackupStatistic::TOOL_NAME, 'class' => BackupStatistic::class],
			'B5' => ['name' => BackupSendStatus::TOOL_NAME, 'class' => BackupSendStatus::class],
			'B6' => ['name' => BackupGetList::TOOL_NAME, 'class' => BackupGetList::class],
		];
	}

	/**
	 * Gets tools data for cli.
	 * @return array Tools data.
	 */
	public function get_tools_cli() : array {
		return \array_merge($this->tools_cli, [
			'--interactive' => [
				'class' => null,
				'name' => null,
				'arguments' => '',
			],
		]);
	}

	/**
	 * Register CLI tool.
	 * @param object $cli_tool
	 * @return void
	 */
	public function register_tool_cli(object $cli_tool) : void {
		$this->tools_cli[$cli_tool->command] = $cli_tool->params;
	}

	/**
	 * Cleanup trash folder.
	 * @param ?string $disk Trash folder path.
	 * @param int $days Files age for removal.
	 * @return object Results.
	 */
	public function cleanup_trash_folder(?string $disk, int $days) : object {
		if(\is_null($disk) || $days <= 0){
			return (object)[
				'quantity' => 0,
				'bytes' => 0,
			];
		}
		$path = $this->get_path("$disk/.Trash");
		$deleted_quantity = 0;
		$deleted_bytes = 0;
		$delete_timestamp = \date('U') - (86400 * $days);
		$folders = $this->get_folders($path, false, false);
		foreach($folders as $folder){
			$folder_date = \pathinfo($folder, PATHINFO_BASENAME);
			if(!\preg_match('/^(?<year>\d{4})-(?<month>0[1-9]|1[0-2])-(?<day>0[1-9]|[12]\d|3[01]) (?<hour>[01]\d|2[0-3])_(?<minute>[0-5]\d)_(?<second>[0-5]\d)$/', $folder_date)) continue;
			$folder_timestamp = \strtotime(\str_replace("_", ":", $folder_date));
			if($folder_timestamp <= $delete_timestamp){
				$this->process_files($folder, function(string $file) use (&$deleted_bytes, &$deleted_quantity) : void {
					$deleted_quantity++;
					$deleted_bytes += \filesize($file);
					$this->echo("Delete $file");
					$this->delete($file);
				});
				$this->echo("Recursive remove directory $folder");
				$this->rrmdir($folder);
			}
		}
		return (object)[
			'quantity' => $deleted_quantity,
			'bytes' => $deleted_bytes,
		];
	}

	/**
	 * Cleanup logs folder.
	 * @param ?string $path Logs folder path.
	 * @param int $days Files age for removal.
	 * @return object Results.
	 */
	public function cleanup_logs_folder(?string $path, int $days) : object {
		if(\is_null($path) || $days <= 0){
			return (object)[
				'quantity' => 0,
				'bytes' => 0,
			];
		}
		$deleted_quantity = 0;
		$deleted_bytes = 0;
		$delete_timestamp = \date('U') - (86400 * $days);
		$folders = $this->get_folders($path, false, false);
		foreach($folders as $folder){
			$folder_date = \pathinfo($folder, PATHINFO_BASENAME);
			if(!\preg_match('/^(?<year>\d{4})-(?<month>0[1-9]|1[0-2])-(?<day>0[1-9]|[12]\d|3[01])$/', $folder_date)) continue;
			$folder_timestamp = \strtotime($folder_date);
			if($folder_timestamp <= $delete_timestamp){
				$this->process_files($folder, function(string $file) use (&$deleted_bytes, &$deleted_quantity) : void {
					$deleted_quantity++;
					$deleted_bytes += \filesize($file);
					$this->delete($file, false);
				}, ['txt']);
				$this->rmdir_empty($folder, false);
			}
		}
		return (object)[
			'quantity' => $deleted_quantity,
			'bytes' => $deleted_bytes,
		];
	}

	/**
	 * Add stats to current array.
	 * @param array $stats Stats data array.
	 * @param string $attribute_id Stat key.
	 * @param int $quantity Stat value quantity.
	 * @param int $bytes Stat value bytes.
	 * @return void
	 */
	public function add_stats(array &$stats, int $attribute_id, int $quantity, int $bytes) : void {
		$stats["{$attribute_id}@quantity"] ??= 0;
		$stats["{$attribute_id}@quantity"] += $quantity;
		$stats["{$attribute_id}@bytes"] ??= 0;
		$stats["{$attribute_id}@bytes"] += $bytes;
	}

	/**
	 * Get stats from current array.
	 * @param array $stats Stats data array.
	 * @param int $attribute_id Stat key.
	 * @return object
	 */
	public function get_stats(array &$stats, int $attribute_id) : object {
		return (object)[
			'quantity' => $stats["{$attribute_id}@quantity"] ?? 0,
			'bytes' => $stats["{$attribute_id}@bytes"] ?? 0,
		];
	}

	/**
	 * Print all stats.
	 * @param array $stats Stats data array.
	 * @param array $extra_data_dable Extra data table.
	 * @return void
	 */
	public function print_stats(array $stats, array $extra_data_dable = []) : void {
		$data_table = [];

		$data_table_stats = [];
		$labels = $this->get_labels_stats();
		foreach($labels as $attribute_id => $name){
			if(($stats["{$attribute_id}@quantity"] ?? 0) == 0) continue;
			$data_table_stats[] = [
				\number_format($stats["{$attribute_id}@quantity"], 0, ".", " ")." files",
				$this->format_bytes($stats["{$attribute_id}@bytes"], 2, false),
				$name,
			];
		}
		if(!empty($data_table_stats)){
			$data_table[] = [""];
			$data_table[] = ["Stats:"];
			$data_table = \array_merge($data_table, $data_table_stats);
			unset($data_table_stats);
		}

		$data_table_errors = [];
		$labels = $this->get_labels_errors();
		foreach($labels as $attribute_id => $name){
			if(($stats["{$attribute_id}@quantity"] ?? 0) == 0) continue;
			$data_table_errors[] = [
				\number_format($stats["{$attribute_id}@quantity"], 0, ".", " ")." files",
				$this->format_bytes($stats["{$attribute_id}@bytes"], 2, false),
				$name,
			];
		}
		if(!empty($data_table_errors)){
			$data_table[] = [""];
			$data_table[] = ["Errors:"];
			$data_table = \array_merge($data_table, $data_table_errors);
			unset($data_table_errors);
		}

		$this->print_data_table($this->get_data_table(\array_merge($data_table, $extra_data_dable)));
		$this->echo();
	}

	/**
	 * Gets stats labels.
	 * @return array
	 */
	private function get_labels_stats() : array {
		return [
			VD::STATS_FILES_INCLUDED => "Included files",
			VD::STATS_FILES_EXCLUDED => "Excluded files",
			VD::STATS_FILES_UNCHANGED => "Unchanged files",
			VD::STATS_FILES_UNIQUE => "Unique files",
			VD::STATS_FILES_DUPLICATE => "Duplicate files",
			VD::STATS_CHECKSUM_GENERATED => "Checksum generated",
			VD::STATS_CHECKSUM_UPDATED => "Checksum updated",
			VD::STATS_VALIDATION_SUCCESS => "Validation success",
			VD::STATS_FILES_MOVE_SUCCESS => "Files move success",
			VD::STATS_FILES_COPY_SUCCESS => "Files copy success",
			VD::STATS_FILES_TRASH_SUCCESS => "Files trash success",
			VD::STATS_FILES_DELETE_SUCCESS => "Files delete success",
		];
	}

	/**
	 * Gets errors labels.
	 * @return array
	 */
	private function get_labels_errors() : array {
		return [
			VD::STATS_INVALID_PATH => "Invalid path files",
			VD::STATS_UNABLE_TO_COPY => "Unable to copy",
			VD::STATS_UNABLE_TO_ALLOCATE => "Unable to allocate",
			VD::STATS_UNABLE_TO_TRASH => "Unable to trash",
			VD::STATS_VALIDATION_FAILED => "Validation failed",
			VD::STATS_FILES_MOVE_FAILED => "Files move failed",
			VD::STATS_FILES_COPY_FAILED => "Files copy failed",
			VD::STATS_FILES_TRASH_FAILED => "Files trash failed",
			VD::STATS_FILES_DELETE_FAILED => "Files delete failed",
		];
	}

	/**
	 * Sets the name of the current tool and updates the console title.
	 * @param string $name The name of the tool.
	 */
	public function set_tool(string $name) : void {
		parent::set_tool($name);
		$this->init_logs();
	}

	/**
	 * Closes current log files and optionally opens them in an external viewer.
	 * @return void
	 */
	public function interactive_open_logs() : void {
		$this->close_logs();
		if($this->config->get('OPEN_LOG_EVENT', true) && \file_exists($this->log_event->get_path())){
			$this->open_file($this->log_event->get_path());
		}
		if($this->config->get('OPEN_LOG_ERROR', true) && \file_exists($this->log_error->get_path())){
			$this->open_file($this->log_error->get_path());
		}
	}

	/**
	 * Initializes the log file objects (event, error, and data logs).
	 * @return void
	 */
	public function init_logs() : void {
		$this->close_logs();
		$timestamp = \date("Y-m-d/Y-m-d H_i_s");
		$this->log_event = new Logs($this->get_path($this->config->get('LOG_FOLDER')."/{$timestamp} {$this->tool_name} Event.txt"), true, true);
		$this->log_error = new Logs($this->get_path($this->config->get('LOG_FOLDER')."/{$timestamp} {$this->tool_name} Error.txt"), true, true);
		$this->log_data = new Logs($this->get_path($this->config->get('DATA_FOLDER')."/{$timestamp} {$this->tool_name}.txt"), false, true);
		$this->logs_prepared = true;
	}

	/**
	 * Close the log files.
	 * @return void
	 */
	public function close_logs() : void {
		if($this->logs_prepared){
			$this->log_event->close();
			$this->log_error->close();
			$this->log_data->close();
			$this->logs_prepared = false;
		}
	}

	/**
	 * Gets the configured write buffer size in bytes.
	 * @return int|bool The write buffer size in bytes, or false if the configuration value is invalid.
	 */
	public function get_write_buffer() : int|bool {
		return $this->config->get('WRITE_BUFFER_SIZE', 64 * 1024);
	}

	/**
	 * Send JSON to STDOUT
	 * @param array $data Data to be send.
	 * @return void
	 */
	public function json(array $data) : void {
		\fwrite(STDOUT, \json_encode($data));
		\fflush(STDOUT);
	}

	/**
	 * Prints a string to the console, with optional color.
	 * @param string $string The string to print.
	 * @param ?string $color_code The color code (e.g., '0F' for black background, white foreground). Null for default.
	 */
	public function echo(string $string = '', ?string $color_code = null) : void {
		\fwrite(STDOUT, $string.PHP_EOL);
		\fflush(STDOUT);
	}

}

?>